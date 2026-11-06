#!/bin/bash
# tabby theme icons from Haiku's icon set (github.com/haiku/haiku, data/artwork/icons, MIT license).
# Haiku keeps its icons in Icon-O-Matic/HVIF files; convert them to SVG first with icon2icon from
# hvif-tools (github.com/threedeyes/hvif-tools, MIT):  for f in *; do icon2icon "$f" "$f.svg"; done
#
# Usage: bash build-haiku-icons.sh <svg-dir> <out-dir>
#   <svg-dir>  the Haiku icons as SVG, named like File_Person.svg
#   <out-dir>  gets images/, images/files/ and images/dtree/ (emptied first)
# Needs rsvg-convert and ImageMagick (convert, composite, montage). Writes a sample sheet to
# <out-dir>/sample.png. The Haiku logo, the leaf and the Be/Zeta-branded icons are never used.
set -e
SVG=$1; OUT=$2
rm -rf "$OUT"; mkdir -p "$OUT/images/files" "$OUT/images/dtree"
T=$(mktemp -d)
trap 'rm -rf "$T"' EXIT

# render <icon> into a <w>x<h> canvas at <px> (default: the smaller side), centred
render() {  # icon w h px outfile
  local px=${4:-$(( $2 < $3 ? $2 : $3 ))}
  rsvg-convert -w "$px" -h "$px" "$SVG/$1.svg" -o "$T/r.png"
  convert -background none "$T/r.png" -gravity center -extent "${2}x${3}" "PNG32:$5"
}
# greyed-out copy (the "off" icons)
grey() {  # in out
  convert "$1" -colorspace Gray -channel A -evaluate multiply 0.45 +channel "PNG32:$2"
}
# small overlay in the bottom-right corner, the way Haiku badges its icons
badge() {  # base-icon overlay-icon size outfile
  render "$1" "$3" "$3" "" "$T/b.png"
  local o=$(( $3 * 9 / 16 ))
  rsvg-convert -w "$o" -h "$o" "$SVG/$2.svg" -o "$T/o.png"
  composite -gravity southeast "$T/o.png" "$T/b.png" "PNG32:$4"
}
# glossy status ball (green/red/yellow/grey), drawn here
ball() {  # colour dark size px outfile
  cat > "$T/ball.svg" <<EOF
<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">
 <defs><radialGradient id="g" cx="40%" cy="35%" r="65%">
  <stop offset="0" stop-color="#ffffff"/><stop offset="0.25" stop-color="$1"/><stop offset="1" stop-color="$2"/>
 </radialGradient></defs>
 <ellipse cx="34" cy="58" rx="20" ry="4" fill="#000" opacity="0.25"/>
 <circle cx="32" cy="30" r="26" fill="url(#g)" stroke="$2" stroke-width="1.5"/>
</svg>
EOF
  rsvg-convert -w "$4" -h "$4" "$T/ball.svg" -o "$T/r.png"
  convert -background none "$T/r.png" -gravity center -extent "${3}x${3}" "PNG32:$5"
}

I="$OUT/images"
# file                size     Haiku icon
while read -r file w h icon px; do
  [ -z "$file" ] && continue
  render "$icon" "$w" "$h" "$px" "$I/$file"
done <<'MAP'
user.gif            48 48 File_Person_smaller
user.png            24 24 File_Person_smaller
user_group.gif      48 48 App_People
all.gif             48 48 Misc_LAN
who.gif             48 48 App_Pulse
hdd.gif             48 48 Device_Harddisk
make.gif            48 48 Misc_Magic_Wand
make.png            24 24 Misc_Magic_Wand
properties.png      48 48 App_TextSearch
info.gif            16 18 Alert_Info        16
error.gif           16 16 Alert_Stop
download.gif        16 16 Action_Download
download_owner.gif  48 48 File_RSS_Feed
down.gif            48 48 Action_Download
arrow.gif            9  9 Action_GoForward
queued.gif          48 48 App_Clock
time.gif            48 48 App_Clock
locked.gif          16 16 Action_Login
view_nfo.gif        48 48 File_Text
up_dir.gif          48 48 Action_GoUp
uparrow.png         48 48 Action_GoUp_3_Large
downarrow.png       48 48 Action_GoDown_3
folder.gif          16 16 Folder_generic
folder.png          24 24 Folder_generic
folder2.gif         48 48 Folder_generic
edit.png            48 48 App_StyledEdit
delete_on.gif       48 48 Trash_Empty
delete.png          48 48 Trash_Empty
kill.gif            48 48 Action_Stop
run_on.gif          48 48 Action_GoForward_3
seed_on.gif         48 48 Action_GoUp
logout.gif          13 12 Action_Logout
reply.gif           48 48 Mail_Reply
new_message.gif     48 48 Mail_New
old_message.gif     48 48 Mail_MarkRead
tar_down.gif        16 16 File_Archive_ZIP
tar_down.png        48 48 File_Archive_ZIP
MAP

grey "$I/delete_on.gif" "$I/delete_off.gif"
grey "$I/run_on.gif" "$I/run_off.gif"
grey "$I/user.gif" "$I/user_offline.gif"
grey "$I/user.png" "$I/user_offline.png"
badge File_Person Overlay_gear  48 "$I/admin_user.gif"
badge File_Person Overlay_prefs 48 "$I/superadmin.gif"
ball "#3fd13f" "#0f6b0f" 48 30 "$I/green.gif"
ball "#ff4a3d" "#8a1208" 48 30 "$I/red.gif"
ball "#ffd23a" "#9a6a00" 48 30 "$I/yellow.gif"
ball "#b8b8b8" "#5a5a5a" 48 30 "$I/black.gif"

# file-type icons: one per extension, 48px (dir.php shows them at 24px, the dialogs at 16px)
while read -r icon exts; do
  [ -z "$icon" ] && continue
  for e in $exts; do render "$icon" 48 48 "" "$I/files/$e.png"; done
done <<'FILES'
File_Video              avi mov mpeg mpg ogm rm vob wmv mkv mp4 m4v webm flv ts m2ts divx xvid 3gp
File_Audio              ac3 mp3 ogg wav wma midi mid flac m4a aac opus ape dts
File_Playlist           cue m3u m3u8 pls
File_Image_1            bmp gif jpg jpeg png webp tif tiff svg ico
Device_CD               iso img bin nrg mdf mds dmg
File_Archive            cab bz2 xz zst lz lzma
File_Archive_ZIP        zip
File_Archive_RAR        rar
File_Archive_7zip       7z
File_Archive_GZ         gz tgz
File_Archive_TAR        tar
Misc_Box                rpm deb jar apk msi
File_PDF                pdf
File_Text_Open          doc docx odt rtf
File_Spreadsheet_Open   xls xlsx ods csv
File_Chart_Open         ppt pptx odp
File_Text               txt nfo md diz log srt sub ass ssa idx vtt
Misc_Book               man epub mobi azw3 cbz cbr
File_SourceCode         c h java php py js css cpp
File_HTML               html htm
App_Terminal            sh exe bat cmd
File_Task               sfv md5 sha1 sha256 sha512 sha384 sha224 crc b2 sums par2
Action_Login            asc sig gpg pgp pub sign
Action_Download         torrent nzb
File_Generic            unknown
FILES

# file tree (torrent details): icons plus the dotted lines
D="$I/dtree"
render Action_Download 19 18 16 "$D/base.gif"
render Folder_generic  18 18 16 "$D/folder.gif"
render Folder_generic  18 18 16 "$D/folderopen.gif"
render File_Generic    18 18 16 "$D/page.gif"
LINE='#8c8c8c'; BOX='#ffffff'; SIGN='#000000'
dots() {  # x0 y0 x1 y1
  local s="" x y
  if [ "$1" = "$3" ]; then for ((y=$2; y<=$4; y+=2)); do s+="point $1,$y "; done
  else for ((x=$1; x<=$3; x+=2)); do s+="point $x,$2 "; done; fi
  echo "$s"
}
box() {  # plus|minus
  local d="fill $BOX stroke $LINE rectangle 4,4 12,12 stroke $SIGN line 6,8 10,8"
  [ "$1" = plus ] && d+=" line 8,6 8,10"
  echo "$d"
}
draw() { local f=$1; shift; convert -size 18x18 xc:none -fill "$LINE" -stroke none -draw "$*" "PNG32:$D/$f"; }
V="$(dots 8 0 8 17)"; VTOP="$(dots 8 0 8 8)"; H="$(dots 8 8 17 8)"; HBOX="$(dots 14 8 17 8)"
convert -size 18x18 xc:none "PNG32:$D/empty.gif"
draw line.gif          "$V"
draw join.gif          "$V $H"
draw joinbottom.gif    "$VTOP $H"
draw plus.gif          "$V $HBOX $(box plus)"
draw plusbottom.gif    "$VTOP $HBOX $(box plus)"
draw minus.gif         "$V $HBOX $(box minus)"
draw minusbottom.gif   "$VTOP $HBOX $(box minus)"
draw nolines_plus.gif  "$(box plus)"
draw nolines_minus.gif "$(box minus)"

# sample sheet on the theme's window grey
montage -background "#d8d8d8" -fill "#000" -pointsize 9 -label '%f' "$I"/*.gif "$I"/*.png "$I"/files/{mkv,mp3,iso,zip,rar,pdf,txt,exe,torrent,unknown}.png \
    -tile 12x -geometry 48x48+10+6 "$OUT/sample.png"
echo "$(ls "$I" | wc -l) images, $(ls "$I/files" | wc -l) file icons, $(ls "$D" | wc -l) tree images"
