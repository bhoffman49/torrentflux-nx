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

// Torrent search: asks the plug-ins in searchEngines/ and lists their results in one table.
// Each row can copy its magnet link or add the torrent (posted to index.php as a URL upload).
// search.php?magnet=1&engine=<id>&id=<row id> returns {"magnet": ..., "error": ...} for rows whose
// source only gives a .torrent file. Styles: the "Search page" block in each theme's style.css.

include_once("config.php");
include_once("functions.php");
require_once("searchEngines/SearchEngineBase.php");

// turned off in Admin > Search Settings
if (!tfSearchEnabled())
{
    header("Location: index.php");
    exit();
}

$engines = tfSearchEngines();

// magnet lookup for the Copy Magnet button
if (getRequestVar('magnet') != "")
{
    $engine = getRequestVar('engine');
    $out = array('magnet' => "", 'error' => "");
    if (!isset($engines[$engine]))
    {
        $out['error'] = "Unknown search source.";
    }
    else
    {
        $out['magnet'] = $engines[$engine]->magnet(html_entity_decode(getRequestVar('id'), ENT_QUOTES));
        $out['error'] = $engines[$engine]->error;
    }
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    echo json_encode($out);
    exit();
}

$query = trim(html_entity_decode(getRequestVar('q'), ENT_QUOTES));
$source = getRequestVar('engine');
if (!isset($engines[$source])) $source = "";

// run the search on the chosen source, or on all of them
$rows = array();
$errors = array();
$took = 0;
if ($query != "")
{
    $start = microtime(true);
    foreach ($engines as $id => $engine)
    {
        if ($source != "" && $id != $source) continue;
        foreach ($engine->search($query, 50) as $row)
        {
            $row['engine'] = $id;
            $rows[] = $row;
        }
        if ($engine->error != "") $errors[] = $engine->error;
    }
    $took = microtime(true) - $start;
}

// seeds/leechers cell and its sort key ("–" when the source doesn't report peers)
// ($class: tf-search-seeds / tf-search-leech, used by phone.css to label the numbers)
function searchPeers($n, $class)
{
    return ($n === null) ? "<td class=\"tf-run-dim ".$class."\" data-sort=\"-1\">&ndash;</td>" : "<td class=\"".$class."\" data-sort=\"".(int)$n."\">".(int)$n."</td>";
}

DisplayHead(_SEARCH);
?>
<div class="tf-run tf-run-page tf-search">

    <div class="tf-run-pagehead">
        <div class="tf-run-kicker">Torrents</div>
        <h1><?php echo _SEARCH ?></h1>
        <div class="tf-run-status"><?php
    if ($query == "" && count($engines) > 0)
    {
        echo "Search ".htmlentities(implode(", ", array_map(function ($e) { return $e->name; }, $engines)));
    }
    elseif ($query != "")
    {
        echo count($rows)." result".(count($rows) == 1 ? "" : "s")." for &ldquo;".htmlentities($query)."&rdquo; in ".number_format($took, 1)." s";
    }
?></div>
    </div>

    <form class="tf-run-card tf-search-form" action="search.php" method="get">
        <input type="text" name="q" value="<?php echo htmlentities($query, ENT_QUOTES) ?>" placeholder="Search for torrents" maxlength="200" autofocus>
        <select name="engine">
            <option value="">All sources</option>
<?php
    foreach ($engines as $id => $engine)
    {
        echo "            <option value=\"".htmlentities($id, ENT_QUOTES)."\"".($id == $source ? " selected" : "").">".htmlentities($engine->name)."</option>\n";
    }
?>
        </select>
        <input type="submit" value="<?php echo _SEARCH ?>">
    </form>

<?php
    if (count($engines) == 0)
    {
        echo "    <div class=\"tf-run-notice\">No search sources are turned on."
            .(IsAdmin() ? " Turn them on in <a href=\"admin.php?op=searchSettings\">Admin &gt; Search Settings</a>." : " Ask your administrator.")."</div>\n";
    }

    foreach ($errors as $e)
    {
        echo "    <div class=\"tf-run-notice tf-run-notice-error\">".htmlentities($e)."</div>\n";
    }

    if ($query != "")
    {
?>
    <div class="tf-run-section">
        <div class="tf-run-card">
            <table class="tf-run-table tf-search-results" id="tf-search-results">
            <tr class="tf-search-head"><th data-type="text">Name</th><th data-type="num">Size</th><th data-type="num">Seeds</th><th data-type="num">Leechers</th><th data-type="text">Source</th><th></th></tr>
<?php
        foreach ($rows as $r)
        {
            $engine = $engines[$r['engine']];
            $name = htmlentities($r['name'], ENT_QUOTES);
            echo "            <tr data-engine=\"".htmlentities($r['engine'], ENT_QUOTES)."\" data-id=\"".htmlentities($r['id'], ENT_QUOTES)."\""
                ." data-magnet=\"".htmlentities($r['magnet'], ENT_QUOTES)."\" data-torrent=\"".htmlentities($r['torrent'], ENT_QUOTES)."\">";
            echo "<td class=\"tf-search-name\" data-sort=\"".$name."\">"
                .($r['details'] != "" ? "<a href=\"".htmlentities($r['details'], ENT_QUOTES)."\" target=\"_blank\" rel=\"noopener noreferrer\">".$name."</a>" : $name)."</td>";
            echo "<td class=\"tf-search-size\" data-sort=\"".(float)$r['size']."\">".($r['size'] > 0 ? formatBytesToKBMGGB($r['size']) : "&ndash;")."</td>";
            echo searchPeers($r['seeds'], "tf-search-seeds").searchPeers($r['leechers'], "tf-search-leech");
            $sourceName = (isset($r['source']) && $r['source'] != "") ? $r['source'] : $engine->name;
            echo "<td class=\"tf-search-source\" data-sort=\"".htmlentities($sourceName, ENT_QUOTES)."\">".htmlentities($sourceName)."</td>";
            echo "<td class=\"tf-search-actions\"><input type=\"button\" class=\"tf-run-secondary\" value=\"Copy Magnet\" onclick=\"searchCopy(this)\">"
                ."<input type=\"button\" value=\"Add\" onclick=\"searchAdd(this)\"></td>";
            echo "</tr>\n";
        }
        if (count($rows) == 0)
        {
            echo "            <tr><td colspan=\"6\" class=\"tf-run-dim\">Nothing found</td></tr>\n";
        }
?>
            </table>
        </div>
        <div class="tf-run-hint">Click a column heading to sort. Add puts the torrent in your torrent list, ready to run.</div>
    </div>
<?php
    }
?>
    <div class="tf-run-hint tf-run-owner">Only download what you have the right to. Sources are the plug-ins in searchEngines/; see docs/SEARCH.md.</div>
</div>

<form name="searchAddForm" action="index.php" method="post">
    <input type="hidden" name="url_upload" value="">
</form>
<div class="tf-search-toast" id="tf-search-toast" role="status" aria-live="polite"></div>

<script type="text/javascript">
// short message at the bottom of the window
function searchToast(msg, isError)
{
    var t = document.getElementById("tf-search-toast");
    t.textContent = msg;
    t.className = "tf-search-toast tf-search-toast-show" + (isError ? " tf-search-toast-error" : "");
    clearTimeout(t.hideTimer);
    t.hideTimer = setTimeout(function () { t.className = "tf-search-toast"; }, isError ? 6000 : 2500);
}

// the row's magnet link: stored on the row, or looked up by the plug-in (cached on the row)
function searchMagnet(row)
{
    if (row.dataset.magnet) return Promise.resolve(row.dataset.magnet);
    var url = "search.php?magnet=1&engine=" + encodeURIComponent(row.dataset.engine) + "&id=" + encodeURIComponent(row.dataset.id);
    return fetch(url, { credentials: "same-origin", cache: "no-store" })
        .then(function (r) { return r.json(); })
        .then(function (j) {
            if (!j.magnet) throw new Error(j.error || "No magnet link for this result.");
            row.dataset.magnet = j.magnet;
            return j.magnet;
        });
}

// old way: copy from a selected, hidden text box (works on plain http, and only while the click is still "fresh")
function searchCopyOld(text)
{
    var ta = document.createElement("textarea");
    ta.value = text;
    ta.setAttribute("readonly", "");
    ta.style.position = "fixed";
    ta.style.opacity = "0";
    document.body.appendChild(ta);
    ta.select();
    var ok = false;
    try { ok = document.execCommand("copy"); } catch (e) { }
    document.body.removeChild(ta);
    return ok;
}

// clipboard API (https or localhost), else the old way
function searchClipboard(text)
{
    var old = function () {
        if (!searchCopyOld(text)) throw new Error("Your browser blocked the copy.");
    };
    if (navigator.clipboard && window.isSecureContext)
        return navigator.clipboard.writeText(text).catch(old);
    return new Promise(function (resolve) { old(); resolve(); });
}

// the browser refused the copy: show the link in a selected box under the buttons to copy by hand
function searchShowMagnet(row, magnet)
{
    var cell = row.querySelector(".tf-search-actions");
    var box = cell.querySelector(".tf-search-magnetbox");
    if (!box)
    {
        box = document.createElement("input");
        box.type = "text";
        box.readOnly = true;
        box.className = "tf-search-magnetbox";
        box.setAttribute("aria-label", "Magnet link");
        /* own full-width line under the buttons (the phone layout makes this cell a flex row); 16px: no iOS zoom */
        box.style.cssText = "display:block; width:100%; flex:1 1 100%; box-sizing:border-box; margin-top:6px; font-size:16px";
        cell.style.flexWrap = "wrap";
        cell.appendChild(box);
    }
    box.value = magnet;
    box.focus();
    box.select();
    searchToast("Your browser wouldn't copy it - the link is selected below the buttons, copy it from there");
}

// Browsers only let a page write to the clipboard during the click. When the link must be
// looked up first (a few seconds), the copy is handed to the browser as a promise
// (ClipboardItem), so Safari on iPhone/iPad and Chrome still count it as part of the click.
function searchCopy(btn)
{
    var row = btn.closest("tr");
    var copied;
    btn.disabled = true;
    if (row.dataset.magnet)
    {
        copied = searchClipboard(row.dataset.magnet);
    }
    else if (window.ClipboardItem && navigator.clipboard && navigator.clipboard.write && window.isSecureContext)
    {
        var lookup = searchMagnet(row);
        lookup.catch(function () { });
        copied = navigator.clipboard.write([new ClipboardItem({
            "text/plain": lookup.then(function (m) { return new Blob([m], { type: "text/plain" }); })
        })]).catch(function () {
            return lookup.then(searchClipboard);
        });
    }
    else
    {
        copied = searchMagnet(row).then(searchClipboard);
    }
    copied
        .then(function () { searchToast("Magnet link copied"); })
        .catch(function (e) {
            if (row.dataset.magnet) searchShowMagnet(row, row.dataset.magnet);
            else searchToast(e.message, true);
        })
        .then(function () { btn.disabled = false; });
}

// the .torrent file when there is one (no wait for peers), else the magnet link
function searchAdd(btn)
{
    var row = btn.closest("tr");
    var link = row.dataset.torrent || row.dataset.magnet;
    if (!link)
    {
        btn.disabled = true;
        searchMagnet(row)
            .then(function (m) { searchSubmit(m); })
            .catch(function (e) { searchToast(e.message, true); btn.disabled = false; });
        return;
    }
    searchSubmit(link);
}

function searchSubmit(link)
{
    var buttons = document.querySelectorAll(".tf-search-actions INPUT");
    for (var i = 0; i < buttons.length; i++) buttons[i].disabled = true;
    searchToast(link.indexOf("magnet:") == 0 ? "Adding... a magnet link can take up to a minute" : "Adding...");
    document.searchAddForm.url_upload.value = link;
    document.searchAddForm.submit();
}

// sort by a column: numbers high to low first, text A to Z first; click again to reverse
(function () {
    var table = document.getElementById("tf-search-results");
    if (!table) return;
    var heads = table.rows[0].cells;
    for (var c = 0; c < heads.length; c++)
    {
        if (!heads[c].dataset.type) continue;
        heads[c].classList.add("tf-search-sortable");
        heads[c].addEventListener("click", (function (col) { return function () {
            var th = heads[col];
            var num = th.dataset.type == "num";
            var dir = th.dataset.dir ? -Number(th.dataset.dir) : (num ? -1 : 1);
            for (var i = 0; i < heads.length; i++) { delete heads[i].dataset.dir; heads[i].classList.remove("tf-search-up", "tf-search-down"); }
            th.dataset.dir = dir;
            th.classList.add(dir > 0 ? "tf-search-up" : "tf-search-down");
            var body = table.tBodies[0];
            var rows = Array.prototype.slice.call(body.rows, 1).filter(function (r) { return r.dataset.engine; });
            rows.sort(function (a, b) {
                var x = a.cells[col].dataset.sort, y = b.cells[col].dataset.sort;
                return dir * (num ? Number(x) - Number(y) : x.localeCompare(y, undefined, { sensitivity: "base" }));
            });
            rows.forEach(function (r) { body.appendChild(r); });
        }; })(c));
    }
})();
</script>
<?php

DisplayFoot();

?>
