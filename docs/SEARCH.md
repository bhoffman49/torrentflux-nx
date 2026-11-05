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
| `TorznabEngine.php` | Your own [Prowlarr](https://prowlarr.com/) or [Jackett](https://github.com/Jackett/Jackett) | Searches the Torznab feeds you add in Admin > Search Settings. Off until you add a feed. |

TorrentFlux NX only ships plug-ins for official APIs. What you download is your responsibility
(see [DISCLAIMER.md](../DISCLAIMER.md)).

## Admin > Search Settings

- **Enable Search** shows or hides Search in the menu for everyone.
- **Sources** turns each plug-in on or off.
- **Torznab Feeds**, one per line: `Name | feed URL | API key`.
  - Prowlarr: one line per indexer, with the URL Prowlarr shows for it, e.g. `http://192.168.1.10:9696/1/`.
  - Jackett: the "all indexers" feed, e.g. `http://192.168.1.10:9117/api/v2.0/indexers/all/results/torznab/`.
  - `api` is added to a URL that doesn't end in it. The TorrentFlux server fetches the feed, so use an
    address it can reach; in Docker, `127.0.0.1` is the TorrentFlux container itself.
  - **Test the saved feeds** checks each feed's address and API key.

Feeds are searched at the same time, and a feed that takes longer than 30 seconds is skipped with a
notice. Download links from Prowlarr and Jackett contain the API key, so they stay on the server: Copy
Magnet and Add ask the server for the link instead. The Source column shows the feed and the indexer
(e.g. "Prowlarr: LinuxTracker").

Upgrading from 1.0.0 needs no database change: search is on and both sources are on until you change
them here.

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
    public $about = "One line for Admin > Search Settings.";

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

A plug-in that needs setting up first overrides `ready()` to return false until it is; it is then
left out of the search page. A row may also set `'source'` to name a feed in the Source column.
`$this->fetchMany($urls, $timeout)` fetches several URLs at once (see `TorznabEngine.php`).

Only write plug-ins for sources whose terms allow it, preferably through an official API.
