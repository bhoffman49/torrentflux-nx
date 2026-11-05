<?php

/*************************************************************
*  TorrentFlux - PHP Torrent Manager
*  www.torrentflux.com
**************************************************************/
/*
    This file is part of TorrentFlux.

    TorrentFlux is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation; either version 2 of the License, or
    (at your option) any later version.

    TorrentFlux is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with TorrentFlux; if not, write to the Free Software
    Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
*/

// Search plug-ins. Every file in this folder named <Name>Engine.php defines a class <Name>Engine
// that extends tfSearchEngine. search() returns rows in one shared format, so the search page can
// mix and sort results from several sources:
//
//   name      title of the torrent
//   size      bytes (float), 0 when unknown
//   seeds     int, or null when the source doesn't say
//   leechers  int, or null
//   magnet    magnet: link, or "" when it has to be looked up (see magnet())
//   torrent   URL of the .torrent file, or ""
//   details   URL of the source's page for this torrent, or ""
//   id        the source's own id, passed back to magnet()
//
// Only add plug-ins for sources you are allowed to use. TorrentFlux NX ships plug-ins for
// official APIs only.

abstract class tfSearchEngine
{
    public $name = "";      // shown in the Source column and Admin > Search Settings
    public $site = "";      // home page of the source
    public $error = "";     // set when search() or magnet() fails

    // run a search; returns an array of result rows (see above), empty on failure with $error set
    abstract public function search($query, $limit = 50);

    // the magnet link for a row whose magnet was "", by its id; "" with $error set on failure
    public function magnet($id)
    {
        $this->error = "No magnet link for this result.";
        return "";
    }

    // HTTP GET; returns the body, or false with $error set
    protected function fetch($url, $headers = array(), $timeout = 20)
    {
        global $cfg;
        $version = isset($cfg["version"]) ? str_replace("NX ", "", $cfg["version"]) : "1";
        $agent = "TorrentFlux-NX/".$version." (+https://github.com/bhoffman49/torrentflux-nx)";
        $ctx = stream_context_create(array('http' => array(
            'method' => 'GET', 'ignore_errors' => true, 'timeout' => $timeout, 'follow_location' => 1,
            'max_redirects' => 5, 'user_agent' => $agent,
            'header' => implode("\r\n", $headers))));
        $body = @file_get_contents($url, false, $ctx);
        $code = 0;
        foreach ((isset($http_response_header) ? $http_response_header : array()) as $h)
        {
            if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $code = (int)$m[1];
        }
        if ($body === false || $code == 0)
        {
            $this->error = $this->name.": could not connect.";
            return false;
        }
        if ($code != 200)
        {
            $this->error = $this->name.": the server answered HTTP ".$code.".";
            return false;
        }
        return $body;
    }
}

// magnet link for the raw contents of a .torrent file: btih is the SHA-1 of the bencoded info
// dictionary exactly as it appears in the file. Returns "" if the data isn't a valid torrent.
function tfTorrentToMagnet($data)
{
    if (!is_string($data) || $data === "" || $data[0] != "d") return "";
    $pos = 1;
    $len = strlen($data);
    $infoStart = -1;
    $infoEnd = -1;
    $fields = array();
    while ($pos < $len && $data[$pos] != "e")
    {
        $keyEnd = tfBencodeEnd($data, $pos);
        if ($keyEnd < 0 || !ctype_digit($data[$pos])) return "";
        $colon = strpos($data, ":", $pos);
        $key = substr($data, $colon + 1, $keyEnd - $colon - 1);
        $valEnd = tfBencodeEnd($data, $keyEnd);
        if ($valEnd < 0) return "";
        if ($key == "info")
        {
            $infoStart = $keyEnd;
            $infoEnd = $valEnd;
        }
        $fields[$key] = array($keyEnd, $valEnd);
        $pos = $valEnd;
    }
    if ($pos >= $len || $infoStart < 0) return "";

    require_once(dirname(__FILE__)."/../BDecode.php");
    $info = BDecode(substr($data, $infoStart, $infoEnd - $infoStart));
    $magnet = "magnet:?xt=urn:btih:".sha1(substr($data, $infoStart, $infoEnd - $infoStart));
    if (is_array($info) && isset($info["name"])) $magnet .= "&dn=".rawurlencode($info["name"]);

    // trackers: announce plus announce-list, without repeats
    $trackers = array();
    if (isset($fields["announce"]))
    {
        $a = BDecode(substr($data, $fields["announce"][0], $fields["announce"][1] - $fields["announce"][0]));
        if (is_string($a)) $trackers[] = $a;
    }
    if (isset($fields["announce-list"]))
    {
        $list = BDecode(substr($data, $fields["announce-list"][0], $fields["announce-list"][1] - $fields["announce-list"][0]));
        if (is_array($list))
        {
            foreach ($list as $tier)
            {
                foreach ((is_array($tier) ? $tier : array()) as $t)
                {
                    if (is_string($t)) $trackers[] = $t;
                }
            }
        }
    }
    foreach (array_unique($trackers) as $t)
    {
        $magnet .= "&tr=".rawurlencode($t);
    }
    return $magnet;
}

// offset just past the bencoded value that starts at $pos, or -1 if it is malformed
function tfBencodeEnd($data, $pos, $depth = 0)
{
    $len = strlen($data);
    if ($pos >= $len || $depth > 64) return -1;
    $c = $data[$pos];
    if ($c == "i")
    {
        $e = strpos($data, "e", $pos);
        return ($e === false) ? -1 : $e + 1;
    }
    if ($c == "l" || $c == "d")
    {
        $pos++;
        while ($pos < $len && $data[$pos] != "e")
        {
            $pos = tfBencodeEnd($data, $pos, $depth + 1);
            if ($pos < 0) return -1;
        }
        return ($pos < $len) ? $pos + 1 : -1;
    }
    if (ctype_digit($c))
    {
        $colon = strpos($data, ":", $pos);
        if ($colon === false || !ctype_digit(substr($data, $pos, $colon - $pos))) return -1;
        $end = $colon + 1 + (int)substr($data, $pos, $colon - $pos);
        return ($end <= $len) ? $end : -1;
    }
    return -1;
}

// the installed plug-ins, as name => object (file InternetArchiveEngine.php => "InternetArchive")
function tfSearchEngines()
{
    $engines = array();
    foreach (glob(dirname(__FILE__)."/*Engine.php") as $file)
    {
        $id = basename($file, "Engine.php");
        if (!preg_match('/^[A-Za-z0-9_]+$/', $id)) continue;
        include_once($file);
        $class = $id."Engine";
        if (class_exists($class) && is_subclass_of($class, "tfSearchEngine"))
        {
            $engines[$id] = new $class();
        }
    }
    ksort($engines);
    return $engines;
}

?>
