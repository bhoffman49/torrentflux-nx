# Torrent search

**Search** in the top menu opens `search.php`. It asks every search plug-in for results and lists
them in one table. Click a column heading to sort. Each row has:

- **Copy Magnet**: copies the magnet link to the clipboard.
- **Add**: puts the torrent in your torrent list, the same as pasting its link into
  "URL upload" on the main page.
- The name links to the source's own page for that torrent.

## Included sources

| Plug-in | Source | Notes |
|---|---|---|
| `InternetArchiveEngine.php` | [Internet Archive](https://archive.org/) | Public domain and openly licensed films, music, software and books, via the official search API. The Archive seeds its own torrents; the API doesn't report peers, so Seeds and Leechers show "–". |

TorrentFlux NX only ships plug-ins for official APIs. What you download is your responsibility
(see [DISCLAIMER.md](../DISCLAIMER.md)).

## Writing a plug-in

A plug-in is one file in `html/searchEngines/` named `<Name>Engine.php`, defining a class
`<Name>Engine` that extends `tfSearchEngine` (see `SearchEngineBase.php`). It is picked up
automatically.

```php
<?php
require_once(dirname(__FILE__)."/SearchEngineBase.php");

class ExampleEngine extends tfSearchEngine
{
    public $name = "Example";               // shown in the Source column
    public $site = "https://example.org/";

    public function search($query, $limit = 50)
    {
        $this->error = "";
        $body = $this->fetch("https://example.org/api?q=".rawurlencode($query));
        if ($body === false) return array();   // fetch() has set $this->error
        $rows = array();
        foreach (json_decode($body, true) as $hit)
        {
            $rows[] = array(
                'name'     => $hit["title"],
                'size'     => (float)$hit["bytes"],   // 0 when unknown
                'seeds'    => (int)$hit["seeders"],   // null when unknown
                'leechers' => (int)$hit["leechers"],  // null when unknown
                'magnet'   => $hit["magnet"],         // "" to look it up later with magnet()
                'torrent'  => "",                     // URL of the .torrent file, or ""
                'details'  => $hit["page"],           // the source's page, or ""
                'id'       => (string)$hit["id"]);    // passed back to magnet()
        }
        return $rows;
    }
}
```

If a source only gives `.torrent` files, return `'magnet' => ""` and override
`magnet($id)`: download the file with `$this->fetch()` and pass it to
`tfTorrentToMagnet($data)`. `InternetArchiveEngine.php` does exactly that.

Only write plug-ins for sources whose terms allow it, preferably through an official API.
