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

include_once("config.php");
include_once("functions.php");

checkUserPath();

// Setup some defaults if they are not set.
$del = getRequestVar('del');
$down = getRequestVar('down');
$tar = getRequestVar('tar');
$dir = stripslashes(urldecode(getRequestVar('dir')));
if (strpos(stripslashes($dir),"../")===false) {} else {echo "Can't go to parent directories!";exit;}

// Are we to delete something?
if ($del != "")
{
    $current = "";
    // The following lines of code were suggested by Jody Steele jmlsteele@stfu.ca
    // this is so only the owner of the file(s) or admin can delete
    // we need to strip slashes twice in some circumstances
    // Ex.  If we are trying to delete test/tester's file/test.txt
    //    $del will be "test/tester\\\'s file/test.txt"
    //    one strip will give us "test/tester\'s file/test.txt
    //    the second strip will give us the correct
    //        "test/tester's file/test.txt"

    $del = stripslashes(stripslashes($del));

    if (tfDataPath($del, true) !== false)
    {
        // Yes, then delete it (inside the user's own folder, or anywhere in data/ for an admin)
        avddelete($cfg["path"].$del);

        $arTemp = explode("/", $del);
        if (count($arTemp) > 1)
        {
            array_pop($arTemp);
            $current = implode("/", $arTemp);
        }
        AuditAction($cfg["constants"]["fm_delete"], $del);
    }
    else
    {
        AuditAction($cfg["constants"]["error"], "ILLEGAL DELETE: ".$cfg['user']." tried to delete ".$del);
    }

    header("Location: dir.php?dir=".urlencode($current));
    exit();
}

// Are we to download something?
if ($down != "" && $cfg["enable_file_download"])
{
    $current = "";
    // Yes, then download it

    // we need to strip slashes twice in some circumstances
    // Ex.  If we are trying to download test/tester's file/test.txt
    // $down will be "test/tester\\\'s file/test.txt"
    // one strip will give us "test/tester\'s file/test.txt
    // the second strip will give us the correct
    //  "test/tester's file/test.txt"

    $down = stripslashes(stripslashes($down));

    if (tfDataPath($down) !== false)
    {
        $path = tfDataPath($down);

        $p = explode(".", $path);
        $pc = count($p);

        $f = explode("/", $path);
        $file = array_pop($f);
        $arTemp = explode("/", $down);
        if (count($arTemp) > 1)
        {
            array_pop($arTemp);
            $current = implode("/", $arTemp);
        }

        if (is_file($path))
        {
            header("Content-type: application/octet-stream\n");
            header("Content-disposition: attachment; filename=\"".str_replace('"', "", $file)."\"\n");
            header("Content-transfer-encoding: binary\n");
            header("Content-length: " . file_size($path) . "\n");

            // write the session to close so you can continue to browse on the site.
            session_write_close();

            // straight from PHP: the old popen("cat \"$path\"") ran $(...) in file names
            while (ob_get_level() > 0)
            {
                ob_end_clean();
            }
            readfile($path);

            AuditAction($cfg["constants"]["fm_download"], $down);
            exit();
        }
        else
        {
            AuditAction($cfg["constants"]["error"], "File Not found for download: ".$cfg['user']." tried to download ".$down);
        }
    }
    else
    {
        AuditAction($cfg["constants"]["error"], "ILLEGAL DOWNLOAD: ".$cfg['user']." tried to download ".$down);
    }
    header("Location: dir.php?dir=".urlencode($current));
    exit();
}

// Are we to download something?
if ($tar != "" && $cfg["enable_file_download"])
{
    $current = "";
    // Yes, then tar and download it

    // we need to strip slashes twice in some circumstances
    // Ex.  If we are trying to download test/tester's file/test.txt
    // $down will be "test/tester\\\'s file/test.txt"
    // one strip will give us "test/tester\'s file/test.txt
    // the second strip will give us the correct
    //  "test/tester's file/test.txt"

    $tar = stripslashes(stripslashes($tar));

    if (tfDataPath($tar) !== false)
    {
        // This prevents the script from getting killed off when running lengthy tar jobs.
        ini_set("max_execution_time", 3600);
        $tar = tfDataPath($tar);

        $arTemp = explode("/", $tar);
        if (count($arTemp) > 1)
        {
            array_pop($arTemp);
            $current = implode("/", $arTemp);
        }

        // Find out if we're really trying to access a file within the
        // proper directory structure. Sadly, this way requires that $cfg["path"]
        // is a REAL path, not a symlinked one. Also check if $cfg["path"] is part
        // of the REAL path.
        if (is_dir($tar))
        {
            $sendname = basename($tar);

            switch ($cfg["package_type"])
            {
                Case "tar":
                    $command = "tar cf - ".escapeshellarg("./".$sendname);
                    break;
                Case "zip":
                    $command = "zip -0r - ".escapeshellarg("./".$sendname);
                    break;
                default:
                    $cfg["package_type"] = "tar";
                    $command = "tar cf - ".escapeshellarg("./".$sendname);
                    break;
            }

            // HTTP/1.0
            header("Pragma: no-cache");
            header("Content-Description: File Transfer");
            header("Content-Type: application/force-download");
            header('Content-Disposition: attachment; filename="'.str_replace('"', "", $sendname).'.'.$cfg["package_type"].'"');

            // write the session to close so you can continue to browse on the site.
            session_write_close();

            // Make it a bit easier for tar/zip.
            chdir(dirname($tar));
            passthru($command);

            AuditAction($cfg["constants"]["fm_download"], $sendname.".".$cfg["package_type"]);
            exit();
        }
        else
        {
            AuditAction($cfg["constants"]["error"], "Illegal download: ".$cfg['user']." tried to download ".$tar);
        }
    }
    else
    {
        AuditAction($cfg["constants"]["error"], "ILLEGAL TAR DOWNLOAD: ".$cfg['user']." tried to download ".$tar);
    }
    header("Location: dir.php?dir=".urlencode($current));
    exit();
}

if ($dir == "")
{
    unset($dir);
}

if (isset($dir))
{
    if (preg_match("(\.\.)", $dir))
    {
        unset($dir);
    }
    else
    {
        $dir = $dir."/";
    }
}

DisplayHead(_DIRECTORYLIST);
?>

<!-- MakeTorrent(): Make Torrent opens in the dialog over the page -->
<script src="rundialog.js?v=<?php echo @filemtime("rundialog.js") ?>" type="text/javascript"></script>
<script language="JavaScript">

function ConfirmDelete(file)
{
    return confirm("<?php echo _ABOUTTODELETE ?>: " + file)
}

function checkCheck(thisIn)
{
    var form = thisIn.form, i = 0;
    for(i=0; i < form.length; i++)
    {
        if(form[i].type == 'checkbox' && form[i].name != 'checkall')
        {
            form[i].checked = thisIn.checked;
        }
    }
}

</script>

<?php

displayDriveSpaceBar(getDriveSpace($cfg["path"]));
echo "<br>";

// File upload into this folder (upload.js sends it to upload.php): users into their own folder, admins anywhere
$upDir = isset($dir) ? html_entity_decode($dir, ENT_QUOTES) : "";
$upUser = strtolower($cfg["user"]);
if ((IsAdmin() || strpos(strtolower($upDir), $upUser."/") === 0) && file_exists($cfg["path"].$upDir))
{
?>
<div class="tf-run tf-up" id="tf-up" data-dir="<?php echo htmlentities($upDir, ENT_QUOTES) ?>">
    <div class="tf-up-row">
        <span class="tf-up-title">Upload to <b><?php echo htmlentities($upDir != "" ? $upDir : "/", ENT_QUOTES) ?></b></span>
        <label class="tf-up-pick"><input type="file" id="tf-up-files" multiple>Choose files</label>
        <span id="tf-up-chosen" class="tf-run-dim">or drop files here</span>
        <input type="button" id="tf-up-go" value="Upload" disabled>
    </div>
    <div id="tf-up-progress" hidden>
        <div class="tf-up-line"><span id="tf-up-name"></span><span id="tf-up-stats" class="tf-run-dim"></span></div>
        <div class="tf-up-barrow"><div class="tf-run-bar"><span id="tf-up-bar"></span></div><input type="button" class="tf-run-secondary" id="tf-up-cancel" value="Cancel"></div>
    </div>
    <div id="tf-up-msg"></div>
</div>
<script src="upload.js?v=<?php echo @filemtime("upload.js") ?>" type="text/javascript" defer></script>
<?php
}

if(!isset($dir)) $dir = "";

if (!file_exists($cfg["path"].$dir))
{
    echo "<strong>".htmlentities($dir)."</strong> could not be found or is not valid.";
}
else
{
    ListDirectory($cfg["path"].$dir);
}

DisplayFoot();


//**************************************************************************
// ListDirectory()
// This method reads files and directories in the specified path and
// displayes them.
function ListDirectory($dirName)
{
    global $dir, $cfg;
    $bgLight = $cfg["bgLight"];
    $bgDark = $cfg["bgDark"];
    $entrys = array();

    $bg = $bgLight;

    $dirName = stripslashes($dirName);

    if (isset($dir))
    {
        //setup default parent directory URL
        $parentURL = "dir.php";

        //get the real parentURL
        if (preg_match("/^(.+)\/.+$/",$dir,$matches) == 1)
        {
            $parentURL="dir.php?dir=" . urlencode($matches[1]);
        }

        // tf-dir / tf-d-* classes: phone.css turns the rows into cards on narrow screens
        echo "<table cellpadding=2 width=740 class=\"tf-dir\">";
        echo '<form action="multi.php" method="post" name="multidir">';
        echo '<input type="hidden" name="action" value="fileDelete" />';
        echo '<tr class="tf-dir-top"><td colspan="2" class="tf-d-up">';
        echo "<a href=\"" . $parentURL . "\"><img src=\"".ThemeImages()."up_dir.gif\" width=16 height=16 title=\""._BACKTOPARRENT."\" border=0>["._BACKTOPARRENT."]</a>";
        echo '</td>';
        echo '<td align="right" class="tf-d-multi">Multi-Delete-&gt;</td>';
        echo '<td align="right" class="tf-d-act"><a href="javascript:document.multidir.submit()" onclick="return ConfirmDelete(\'Multiple Files\')">';
        echo '<img src="'.ThemeImages().'delete_on.gif" title="Delete Multiple Files" border="0" height="16" width="16"></a>';
        echo '<input type="checkbox" onclick="checkCheck(this);" /></td></tr>';
    }

    $handle = opendir($dirName);
    while($entry = readdir($handle))
    {
        $entrys[] = $entry;
    }
    natsort($entrys);

    foreach($entrys as $entry)
    {
        if ($entry != "." && $entry != ".." && substr($entry, 0, 1) != ".")
        {
            if (@is_dir($dirName.$entry))
            {
                echo "<tr bgcolor=\"".$bg."\" class=\"tf-dir-row tf-dir-folder\"><td class=\"tf-d-name\"><a href=\"dir.php?dir=".urlencode($dir.$entry)."\"><img src=\"".ThemeImages()."folder2.gif\" width=\"16\" height=\"16\" title=\"".$entry."\" border=\"0\" align=\"absmiddle\">".$entry."</a></td>";
                echo "<td class=\"tf-d-size\">&nbsp;</td>";
                echo "<td class=\"tf-d-date\">&nbsp;</td>";
                echo "<td align=\"right\" class=\"tf-d-act\">";

                if ($cfg["enable_maketorrent"])
                {
                    echo "<a href=\"JavaScript:MakeTorrent('maketorrent.php?path=".urlencode($dir.$entry)."')\"><img src=\"".ThemeImages()."make.gif\" width=16 height=16 title=\"Make Torrent\" border=0></a>";
                }

                if ($cfg["enable_file_download"])
                {
                    echo "<a href=\"dir.php?tar=".urlencode($dir.$entry)."\"><img src=\"".ThemeImages()."tar_down.png\" width=24 height=24 title=\"Download as ".$cfg["package_type"]."\" border=0></a>";
                }

                // The following lines of code were suggested by Jody Steele jmlsteele@stfu.ca
                // this is so only the owner of the file(s) or admin can delete
                // only give admins and users who "own" this directory
                // the ability to delete sub directories
                if(IsAdmin($cfg["user"]) || preg_match("/^" . $cfg["user"] . "/",$dir))
                {
                    echo "<a href=\"dir.php?del=".urlencode($dir.$entry)."\" onclick=\"return ConfirmDelete('".addslashes($entry)."')\"><img src=\"".ThemeImages()."delete_on.gif\" width=16 height=16 title=\""._DELETE."\" border=0></a>";
                    echo "<input type=\"checkbox\" name=\"file[]\" value=\"".urlencode($dir.$entry)."\">";
                }
                else
                {
                    echo "&nbsp;";
                }
                echo "</td></tr>\n";
                if ($bg == $bgLight)
                {
                    $bg = $bgDark;
                }
                else
                {
                    $bg = $bgLight;
                }
            }
            else
            {
                // Do nothing
            }
        }
    }
    closedir($handle);

    $entrys = array();
    $handle = opendir($dirName);
    while($entry = readdir($handle))
    {
        $entrys[] = $entry;
    }
    natsort($entrys);

    foreach($entrys as $entry)
    {
        // hidden files (like uploads in progress) are not listed
        if ($entry != "." && $entry != ".." && substr($entry, 0, 1) != ".")
        {
            if (@is_dir($dirName.$entry))
            {
                // Do nothing
            }
            else
            {
                $arStat = @lstat($dirName.$entry);
                $arStat[7] = ( $arStat[7] == 0 )? file_size( $dirName . $entry ) : $arStat[7];
                if (array_key_exists(10,$arStat))
                {
                        $timeStamp = $arStat[10];
                }
                else
                {
                    $timeStamp = "";
                }
                $fileSize = number_format(((float)$arStat[7])/1024);
                // Code added by Remko Jantzen to assign an icon per file-type. But when not
                // available all stays the same.
                $image=ThemeImages()."time.gif";
                $imageOption=ThemeImages()."files/".getExtension($entry).".png";
                if (file_exists("./".$imageOption))
                {
                    $image = $imageOption;
                }

                echo "<tr bgcolor=\"".$bg."\" class=\"tf-dir-row tf-dir-file\">";
                echo "<td class=\"tf-d-name\">";

                // Can users download files?
                if ($cfg["enable_file_download"])
                {
                    // Yes, let them download
                    echo "<a href=\"dir.php?down=".urlencode($dir.$entry)."\" >";
                    echo "<img src=\"".$image."\" width=\"16\" height=\"16\" alt=\"".$entry."\" border=\"0\"></a>";
                    echo "<a href=\"dir.php?down=".urlencode($dir.$entry)."\" >".$entry."</a>";
                }
                else
                {
                    // No, just show the name
                    echo "<img src=\"".$image."\" width=\"16\" height=\"16\" alt=\"".$entry."\" border=\"0\">";
                    echo $entry;
                }

                echo "</td>";
                echo "<td align=\"right\" class=\"tf-d-size\">".$fileSize." KB</td>";
                echo "<td class=\"tf-d-date\">".date("m-d-Y g:i a", $timeStamp)."</td>";
                echo "<td align=\"right\" class=\"tf-d-act\">";

                if( $cfg["enable_view_nfo"] && (( substr( strtolower($entry), -4 ) == ".nfo" ) || ( substr( strtolower($entry), -4 ) == ".txt" ))  )
                {
                    echo "<a href=\"viewnfo.php?path=".urlencode(addslashes($dir.$entry))."\"><img src=\"".ThemeImages()."view_nfo.gif\" width=16 height=16 title=\"View '$entry'\" border=0></a>";
                }

                if ($cfg["enable_maketorrent"])
                {
                    echo "<a href=\"JavaScript:MakeTorrent('maketorrent.php?path=".urlencode($dir.$entry)."')\"><img src=\"".ThemeImages()."make.gif\" width=16 height=16 title=\"Make Torrent\" border=0></a>";
                }

                if ($cfg["enable_file_download"])
                {
                    // Show the download button
                    echo "<a href=\"dir.php?down=".urlencode($dir.$entry)."\" >";
                    echo "<img src=\"".ThemeImages()."download_owner.gif\" width=16 height=16 title=\"Download\" border=0>";
                    echo "</a>";
                }

                // The following lines of code were suggested by Jody Steele jmlsteele@stfu.ca
                // this is so only the owner of the file(s) or admin can delete
                // only give admins and users who "own" this directory
                // the ability to delete files
                if(IsAdmin($cfg["user"]) || preg_match("/^" . $cfg["user"] . "/",$dir))
                {
                    echo "<a href=\"dir.php?del=".urlencode($dir.$entry)."\" onclick=\"return ConfirmDelete('".addslashes($entry)."')\"><img src=\"".ThemeImages()."delete_on.gif\" width=16 height=16 title=\""._DELETE."\" border=0></a>";
                    echo "<input type=\"checkbox\" name=\"file[]\" value=\"".urlencode($dir.$entry)."\">";
                }
                else
                {
                    echo "&nbsp;";
                }
                echo "</td></tr>\n";

                if ($bg == $bgLight)
                {
                    $bg = $bgDark;
                }
                else
                {
                    $bg = $bgLight;
                }
            }
        }
    }
    closedir($handle);
    echo "</table>";
}

// ***************************************************************************
// ***************************************************************************
// Checks for the location of the users directory
// If it does not exist, then it creates it.
function checkUserPath()
{
    global $cfg;
    // is there a user dir?
    if (!is_dir($cfg["path"].$cfg["user"]))
    {
        //Then create it
        mkdir($cfg["path"].$cfg["user"], 0777);
    }
}


// This function returns the extension of a given file.
// Where the extension is the part after the last dot.
// When no dot is found the noExtensionFile string is
// returned. This should point to a 'unknown-type' image
// time by default. This string is also returned when the
// file starts with an dot.
function getExtension($fileName)
{
    $noExtensionFile="unknown"; // The return when no extension is found

    //Prepare the loop to find an extension
    $length = -1*(strlen($fileName)); // The maximum negative value for $i
    $i=-1; //The counter which counts back to $length

    //Find the last dot in an string
    while (substr($fileName,$i,1) != "." && $i > $length) {$i -= 1; }

    //Get the extension (with dot)
    $ext = substr($fileName,$i);

    //Decide what to return.
    if (substr($ext,0,1)==".") {$ext = substr($ext,((-1 * strlen($ext))+1)); } else {$ext = $noExtensionFile;}

    //Return the extension
    return strtolower($ext);
}

?>
