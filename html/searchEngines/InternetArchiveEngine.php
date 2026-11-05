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

// Internet Archive (archive.org): public domain and openly licensed films, music, software and
// books. Uses the official advanced search API; every public item has a .torrent made by the
// Archive, which also seeds it. The API doesn't report peers, so seeds/leechers are null.

require_once(dirname(__FILE__)."/SearchEngineBase.php");

class InternetArchiveEngine extends tfSearchEngine
{
    public $name = "Internet Archive";
    public $site = "https://archive.org/";
    public $about = "Public domain and openly licensed films, music, software and books. No setup needed.";

    public function search($query, $limit = 50)
    {
        $this->error = "";
        // plain words only: drop the Lucene query syntax characters and operators
        $words = preg_split('/\s+/', trim(preg_replace('/[+\-!(){}\[\]^"~*?:\\\\\/&|]+/', ' ', $query)));
        $words = array_values(array_filter($words, function ($w) { return $w !== "" && !in_array($w, array("AND", "OR", "NOT")); }));
        if (count($words) == 0)
        {
            $this->error = $this->name.": nothing to search for.";
            return array();
        }
        // every word in the title, most downloaded first (full-text relevance ranks podcasts and
        // transcripts first, and those items often have no torrent). Collections and accounts have
        // no torrent; lending-library books have no public one.
        $q = "title:(".implode(" AND ", $words).") AND -mediatype:(collection OR account)"
            ." AND -collection:(inlibrary OR printdisabled)";
        $url = "https://archive.org/advancedsearch.php?q=".rawurlencode($q)
            ."&fl%5B%5D=identifier&fl%5B%5D=title&fl%5B%5D=item_size&sort%5B%5D=downloads+desc"
            ."&rows=".max(1, min(100, (int)$limit))."&page=1&output=json";

        $body = $this->fetch($url);
        if ($body === false) return array();
        $json = json_decode($body, true);
        if (!is_array($json) || !isset($json["response"]["docs"]) || !is_array($json["response"]["docs"]))
        {
            $this->error = $this->name.": unexpected answer from the search API.";
            return array();
        }

        $rows = array();
        foreach ($json["response"]["docs"] as $doc)
        {
            $id = isset($doc["identifier"]) ? (string)$doc["identifier"] : "";
            if (!preg_match('/^[A-Za-z0-9._-]+$/', $id)) continue;
            $title = isset($doc["title"]) ? $doc["title"] : $id;
            if (is_array($title)) $title = reset($title);
            $rows[] = array(
                'name'     => (string)$title,
                'size'     => isset($doc["item_size"]) ? (float)$doc["item_size"] : 0,
                'seeds'    => null,
                'leechers' => null,
                'magnet'   => "",
                'torrent'  => "https://archive.org/download/".$id."/".$id."_archive.torrent",
                'details'  => "https://archive.org/details/".$id,
                'id'       => $id);
        }
        return $rows;
    }

    // the magnet comes from the item's .torrent file
    public function magnet($id)
    {
        $this->error = "";
        if (!preg_match('/^[A-Za-z0-9._-]+$/', (string)$id))
        {
            $this->error = $this->name.": bad item id.";
            return "";
        }
        $data = $this->fetch("https://archive.org/download/".$id."/".$id."_archive.torrent");
        if ($data === false)
        {
            $this->error = $this->name.": this item has no torrent.";
            return "";
        }
        $magnet = tfTorrentToMagnet($data);
        if ($magnet === "") $this->error = $this->name.": the torrent file could not be read.";
        return $magnet;
    }
}

?>
