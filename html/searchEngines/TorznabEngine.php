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

// Torznab: the search API of indexer managers such as Prowlarr and Jackett, which you run and set up
// yourself. Feeds are set in Admin > Search Settings (setting torznab_feeds), one per line:
//     Name | feed URL | API key
// e.g. "Prowlarr IA | http://127.0.0.1:9696/1/ | 0123abcd". "api" is added to a URL not ending in it.
//
// Download links carry the API key, so they never go to the browser: search() keeps them in the
// session and the page asks magnet() for them by a hash.

require_once(dirname(__FILE__)."/SearchEngineBase.php");

class TorznabEngine extends tfSearchEngine
{
    public $name = "Torznab";
    public $site = "https://torznab.github.io/spec-1.3-draft/";
    public $about = "Your own Prowlarr or Jackett (or any Torznab feed). Which indexers it searches is your choice and your responsibility.";
    public $feeds = array();   // array(name, api url, api key)

    public function __construct()
    {
        global $cfg;
        $this->feeds = tfTorznabFeeds(isset($cfg["torznab_feeds"]) ? $cfg["torznab_feeds"] : "");
    }

    public function ready()
    {
        return count($this->feeds) > 0;
    }

    // every feed; the errors of failed feeds are joined in $error
    public function search($query, $limit = 50)
    {
        $this->error = "";
        $query = trim($query);
        if ($query === "")
        {
            $this->error = $this->name.": nothing to search for.";
            return array();
        }
        $urls = array();
        foreach ($this->feeds as $i => $feed)
        {
            $urls[$i] = $feed[1]."?t=search&extended=1&limit=".max(1, min(100, (int)$limit))
                ."&q=".rawurlencode($query).($feed[2] != "" ? "&apikey=".rawurlencode($feed[2]) : "");
        }
        // all feeds at once; indexer managers wait for the sites behind them, so allow 30 s
        // (under the 50 s proxy timeout) and let one slow feed not hold up the rest
        $answers = $this->fetchMany($urls, 30);

        $rows = array();
        $errors = array();
        foreach ($this->feeds as $i => $feed)
        {
            $label = $this->name." (".$feed[0].")";
            list($body, $this->error, $this->errorBody) = $answers[$i];
            if ($body === false)
            {
                $this->error = str_replace($this->name.":", $label.":", $this->error);
                $this->explain($label);
                $errors[] = $this->error;
                continue;
            }
            $found = $this->feedRows($feed[0], $body, $label);
            if ($found === false)
            {
                $errors[] = $this->error;
                continue;
            }
            $rows = array_merge($rows, $found);
        }
        $this->error = implode(" ", $errors);
        return $rows;
    }

    // one feed's answer as result rows, or false with $error set
    private function feedRows($feedName, $body, $label)
    {
        $xml = $this->parse($body, $label);
        if ($xml === false) return false;

        if (!isset($_SESSION["tfTorznab"]) || !is_array($_SESSION["tfTorznab"])) $_SESSION["tfTorznab"] = array();
        $rows = array();
        foreach ($xml->channel->item as $item)
        {
            $attr = $this->attributes($item);
            $size = isset($attr["size"]) ? (float)$attr["size"] : (float)$item->size;
            if ($size == 0 && isset($item->enclosure)) $size = (float)$item->enclosure["length"];
            $seeds = isset($attr["seeders"]) ? (int)$attr["seeders"] : null;
            // Torznab "peers" counts everyone, seeders included
            $leechers = isset($attr["leechers"]) ? (int)$attr["leechers"]
                : ((isset($attr["peers"]) && $seeds !== null) ? max(0, (int)$attr["peers"] - $seeds) : null);

            // magnet: the magneturl attribute, else a magnet in guid or link (Prowlarr puts the full
            // one, trackers included, in guid), else looked up later through the download link
            $magnet = isset($attr["magneturl"]) ? (string)$attr["magneturl"] : "";
            if (strncasecmp($magnet, "magnet:", 7) != 0) $magnet = "";
            $link = (string)$item->link;
            if ($link == "" && isset($item->enclosure)) $link = (string)$item->enclosure["url"];
            foreach (array((string)$item->guid, $link) as $m)
            {
                if ($magnet == "" && strncasecmp($m, "magnet:", 7) == 0) $magnet = $m;
            }
            $id = "";
            if (preg_match('#^https?://#i', $link))
            {
                $id = sha1($link);
                $_SESSION["tfTorznab"][$id] = $link;
            }
            // last resort, without trackers (peers come from DHT only): a bare info hash
            if ($magnet == "" && $id == "" && isset($attr["infohash"]) && preg_match('/^[0-9a-f]{40}$/i', $attr["infohash"]))
            {
                $magnet = "magnet:?xt=urn:btih:".strtolower($attr["infohash"])."&dn=".rawurlencode((string)$item->title);
            }
            if ($magnet == "" && $id == "") continue;

            // the indexer's page for the torrent; never a link with the API key in it
            $details = (string)$item->comments;
            if ($details == "") $details = (string)$item->guid;
            if (!preg_match('#^https?://#i', $details) || stripos($details, "apikey") !== false) $details = "";

            $rows[] = array(
                'name'     => (string)$item->title,
                'size'     => $size,
                'seeds'    => $seeds,
                'leechers' => $leechers,
                'magnet'   => $magnet,
                'torrent'  => "",
                'details'  => $details,
                'id'       => $id,
                'source'   => isset($item->jackettindexer) ? $feedName.": ".(string)$item->jackettindexer
                              : (isset($item->prowlarrindexer) ? $feedName.": ".(string)$item->prowlarrindexer : $feedName));
        }
        // keep the session small: the links of the last few hundred results
        if (count($_SESSION["tfTorznab"]) > 500) $_SESSION["tfTorznab"] = array_slice($_SESSION["tfTorznab"], -500, null, true);
        return $rows;
    }

    // the download link from the search (kept in the session): a magnet redirect, or a .torrent file
    public function magnet($id)
    {
        $this->error = "";
        if (!is_string($id) || !isset($_SESSION["tfTorznab"][$id]))
        {
            $this->error = $this->name.": this result has expired, search again.";
            return "";
        }
        $url = $_SESSION["tfTorznab"][$id];
        for ($hop = 0; $hop < 5; $hop++)
        {
            $data = $this->fetch($url, array(), 30, false);
            if ($data !== false)
            {
                $magnet = tfTorrentToMagnet($data);
                if ($magnet === "") $this->error = $this->name.": the download link didn't give a torrent file.";
                return $magnet;
            }
            if ($this->location == "") return "";
            if (strncasecmp($this->location, "magnet:", 7) == 0)
            {
                $this->error = "";
                return $this->location;
            }
            if (!preg_match('#^https?://#i', $this->location))
            {
                // relative redirect
                $p = parse_url($url);
                $this->location = $p["scheme"]."://".$p["host"].(isset($p["port"]) ? ":".$p["port"] : "")
                    .(substr($this->location, 0, 1) == "/" ? "" : "/").$this->location;
            }
            $url = $this->location;
        }
        $this->error = $this->name.": too many redirects.";
        return "";
    }

    // a feed's capabilities request, for the Test link in Admin > Search Settings: "" when it works.
    // Only caps: a test search would make the indexer manager query real sites, which can be slow.
    public function test($feed)
    {
        $url = $feed[1]."?t=caps".($feed[2] != "" ? "&apikey=".rawurlencode($feed[2]) : "");
        $body = $this->fetch($url, array(), 15);
        if ($body === false)
        {
            if (strpos($this->error, "HTTP 401") !== false) return $this->name.": the API key is wrong (HTTP 401).";
            $this->explain($this->name);
            return $this->error;
        }
        if (($xml = $this->parse($body, $this->name)) === false) return $this->error;
        return ($xml->getName() == "caps") ? "" : $this->name.": the answer isn't a Torznab capabilities list.";
    }

    // XML from the feed, or false with $error set (Torznab reports errors as <error code description>)
    private function parse($body, $label)
    {
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, "SimpleXMLElement", LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($xml === false)
        {
            $this->error = $label.": the answer isn't a Torznab feed.";
            return false;
        }
        if ($xml->getName() == "error")
        {
            $this->error = $label.": ".(string)$xml["description"]." (code ".(string)$xml["code"].").";
            return false;
        }
        return $xml;
    }

    // after a failed fetch: use the server's own <error description> when it sent one
    private function explain($label)
    {
        if ($this->errorBody == "") return;
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($this->errorBody, "SimpleXMLElement", LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($xml !== false && $xml->getName() == "error" && (string)$xml["description"] != "")
        {
            $this->error = $label.": ".(string)$xml["description"]." (code ".(string)$xml["code"].").";
        }
    }

    // <torznab:attr name value> (or newznab:attr) as name => value
    private function attributes($item)
    {
        $out = array();
        foreach (array("http://torznab.com/schemas/2015/feed", "http://www.newznab.com/DTD/2010/feeds/attributes/") as $ns)
        {
            foreach ($item->children($ns)->attr as $a)
            {
                // ->attributes(): $a["name"] would look in the element's namespace and find nothing
                $at = $a->attributes();
                $out[strtolower((string)$at["name"])] = (string)$at["value"];
            }
        }
        return $out;
    }
}

// torznab_feeds setting text -> array(name, api url, api key) per usable line
function tfTorznabFeeds($text)
{
    $feeds = array();
    foreach (preg_split('/\r\n|\r|\n/', (string)$text) as $line)
    {
        $parts = array_map("trim", explode("|", $line));
        if (count($parts) < 2 || $parts[0] == "" || !preg_match('#^https?://#i', $parts[1])) continue;
        $url = $parts[1];
        if (!preg_match('#/api/?$#i', $url)) $url = rtrim($url, "/")."/api";
        $feeds[] = array($parts[0], rtrim($url, "/"), isset($parts[2]) ? $parts[2] : "");
    }
    return $feeds;
}

?>
