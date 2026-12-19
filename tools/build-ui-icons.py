"""Build the local Lucide compatibility stylesheet. Existing icon classes remain usable."""
from pathlib import Path
from urllib.request import urlopen
from urllib.parse import quote
import io
import json
import tarfile

VERSION = '0.468.0'
ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'backend/vendor/lucide'
# Aliases retain selectors used by Bootstrap, DataTables and existing AJAX views.
GROUPS = {
 'search': 'search', 'house': 'home dashboard tachometer',
 'users': 'users group', 'user-round': 'user user-o male female child',
 'user-round-plus': 'user-plus', 'user-round-minus': 'user-times',
 'contact-round': 'id-card id-card-o address-card address-card-o vcard vcard-o',
 'briefcase-business': 'briefcase suitcase', 'school': 'institution university building building-o bank',
 'graduation-cap': 'graduation-cap mortar-board', 'book-open': 'book leanpub',
 'notebook-pen': 'pencil-square-o edit pencil-square', 'pencil': 'pencil',
 'pen-line': 'pencil-alt', 'trash-2': 'trash trash-o', 'plus': 'plus',
 'circle-plus': 'plus-circle', 'square-plus': 'plus-square plus-square-o',
 'minus': 'minus', 'circle-minus': 'minus-circle', 'square-minus': 'minus-square minus-square-o',
 'check': 'check', 'check-check': 'check-double', 'circle-check': 'check-circle check-circle-o',
 'square-check': 'check-square check-square-o', 'square': 'square square-o',
 'x': 'times close remove', 'circle-x': 'times-circle times-circle-o',
 'circle': 'circle circle-o dot-circle-o', 'calendar-days': 'calendar calendar-o',
 'calendar-check': 'calendar-check-o calendar-check', 'calendar-x': 'calendar-times-o',
 'clock-3': 'clock-o clock history', 'clipboard-check': 'clipboard tasks',
 'list-checks': 'list-ol list-alt', 'list': 'list list-ul bars navicon reorder',
 'layout-grid': 'th th-large qrcode', 'table-2': 'table columns',
 'file-text': 'file-text file-text-o file file-o sticky-note-o',
 'files': 'files-o copy clone', 'file-down': 'file-pdf-o file-excel-o file-word-o file-powerpoint-o file-archive-o',
 'image': 'picture-o image photo file-image-o', 'images': 'object-group object-ungroup',
 'folder': 'folder folder-o', 'folder-open': 'folder-open folder-open-o',
 'download': 'download cloud-download', 'upload': 'upload cloud-upload',
 'printer': 'print', 'save': 'save floppy-o', 'eye': 'eye', 'eye-off': 'eye-slash',
 'arrow-left': 'arrow-left long-arrow-left', 'arrow-right': 'arrow-right long-arrow-right',
 'arrow-up': 'arrow-up long-arrow-up', 'arrow-down': 'arrow-down long-arrow-down',
 'circle-arrow-right': 'arrow-circle-right arrow-circle-o-right', 'circle-arrow-left': 'arrow-circle-left arrow-circle-o-left',
 'circle-arrow-up': 'arrow-circle-up arrow-circle-o-up', 'circle-arrow-down': 'arrow-circle-down arrow-circle-o-down',
 'chevron-right': 'chevron-right angle-right caret-right', 'chevron-left': 'chevron-left angle-left caret-left',
 'chevron-down': 'chevron-down angle-down caret-down', 'chevron-up': 'chevron-up angle-up caret-up',
 'chevrons-right': 'angle-double-right forward step-forward fast-forward',
 'chevrons-left': 'angle-double-left backward step-backward fast-backward',
 'chevrons-up': 'angle-double-up', 'chevrons-down': 'angle-double-down',
 'arrow-up-down': 'sort unsorted sort-amount-asc sort-amount-desc exchange',
 'arrow-down-wide-narrow': 'sort-desc sort-down', 'arrow-up-narrow-wide': 'sort-asc sort-up',
 'rotate-cw': 'refresh repeat rotate-right', 'undo-2': 'undo reply mail-reply rotate-left',
 'send': 'send paper-plane paper-plane-o', 'mail': 'envelope envelope-o envelope-square inbox',
 'mail-open': 'envelope-open envelope-open-o', 'message-circle': 'comment comment-o commenting commenting-o',
 'messages-square': 'comments comments-o', 'phone': 'phone phone-square',
 'smartphone': 'mobile mobile-phone', 'bell': 'bell bell-o', 'bell-off': 'bell-slash bell-slash-o',
 'megaphone': 'bullhorn', 'info': 'info info-circle', 'circle-help': 'question question-circle question-circle-o support life-ring',
 'triangle-alert': 'warning exclamation-triangle', 'circle-alert': 'exclamation exclamation-circle',
 'settings': 'cog gear cogs gears', 'sliders-horizontal': 'sliders filter',
 'lock-keyhole': 'lock', 'lock-keyhole-open': 'unlock unlock-alt', 'key-round': 'key',
 'shield-check': 'shield', 'log-out': 'sign-out', 'log-in': 'sign-in', 'power': 'power-off',
 'banknote': 'money', 'wallet': 'credit-card credit-card-alt', 'circle-dollar-sign': 'usd dollar',
 'pound-sterling': 'gbp', 'euro': 'eur euro', 'chart-no-axes-combined': 'line-chart area-chart',
 'chart-column': 'bar-chart bar-chart-o signal', 'chart-pie': 'pie-chart',
 'bus': 'bus', 'truck': 'truck shipping-fast', 'car-front': 'car automobile taxi cab',
 'bed': 'bed hotel', 'utensils': 'cutlery', 'package': 'cube cubes archive dropbox',
 'boxes': 'cubes-stacked', 'shopping-cart': 'shopping-cart cart-plus',
 'hand-coins': 'handshake-o', 'badge-check': 'certificate', 'award': 'trophy',
 'flag': 'flag flag-o flag-checkered', 'map': 'map map-o', 'map-pin': 'map-marker location-arrow',
 'globe': 'globe', 'link': 'link chain chain-broken unlink', 'external-link': 'external-link external-link-square',
 'paperclip': 'paperclip', 'ellipsis': 'ellipsis-h', 'ellipsis-vertical': 'ellipsis-v',
 'maximize': 'expand arrows-alt', 'minimize': 'compress', 'move': 'arrows',
 'grip-vertical': 'arrows-v', 'move-horizontal': 'arrows-h', 'loader-circle': 'spinner circle-o-notch',
 'play': 'play play-circle play-circle-o youtube-play', 'pause': 'pause pause-circle',
 'circle-stop': 'stop stop-circle', 'volume-2': 'volume-up', 'volume-x': 'volume-off',
 'video': 'video-camera film', 'camera': 'camera camera-retro', 'mic': 'microphone',
 'headphones': 'headphones', 'music': 'music', 'laptop': 'laptop', 'monitor': 'desktop',
 'database': 'database', 'server': 'server hdd-o', 'code': 'code terminal',
 'bold': 'bold', 'italic': 'italic', 'underline': 'underline', 'strikethrough': 'strikethrough',
 'align-left': 'align-left', 'align-center': 'align-center', 'align-right': 'align-right',
 'align-justify': 'align-justify', 'indent-increase': 'indent', 'indent-decrease': 'outdent dedent',
 'scissors': 'cut scissors', 'text-cursor': 'font text-height text-width',
 'ruler': 'wrench', 'paintbrush': 'paint-brush magic', 'sun': 'sun-o lightbulb-o',
 'moon': 'moon-o', 'heart': 'heart heart-o heartbeat', 'star': 'star star-o star-half-o star-half',
 'smile': 'smile-o', 'frown': 'frown-o', 'rss': 'rss feed',
 'network': 'sitemap connectdevelop', 'layers': 'ioxhost layer-group',
 'presentation': 'empire', 'newspaper': 'newspaper-o', 'calendar-plus': 'calendar-plus-o',
 'tag': 'tag tags', 'flask-conical': 'flask', 'scale': 'balance-scale', 'zoom-in': 'search-plus',
 'plug': 'plug', 'thumbs-up': 'thumbs-o-up thumbs-up', 'thumbs-down': 'thumbs-o-down thumbs-down',
 'file-video': 'file-video-o', 'languages': 'language', 'zap': 'bolt',
 'list-tree': 'th-list', 'user-round-cog': 'user-secret', 'circle-user-round': 'user-circle user-circle-o',
 'calculator': 'calculator', 'shower-head': 'shower', 'cast': 'chromecast',
 'scan-line': 'barcode', 'fingerprint': 'hand-pointer-o', 'notebook-tabs': 'address-book address-book-o',
}
GLYPHICONS = {
    'search': 'search', 'house': 'home', 'user-round': 'user', 'users': 'user-group',
    'calendar-days': 'calendar', 'clock-3': 'time', 'pencil': 'pencil', 'notebook-pen': 'edit',
    'plus': 'plus', 'minus': 'minus', 'check': 'ok', 'x': 'remove', 'trash-2': 'trash',
    'chevron-left': 'chevron-left', 'chevron-right': 'chevron-right',
    'chevron-up': 'chevron-up', 'chevron-down': 'chevron-down',
    'arrow-left': 'arrow-left', 'arrow-right': 'arrow-right', 'arrow-up': 'arrow-up', 'arrow-down': 'arrow-down',
    'printer': 'print', 'save': 'floppy-disk', 'download': 'download-alt download', 'upload': 'upload',
    'file-text': 'file list-alt', 'list': 'list', 'table-2': 'th-list', 'layout-grid': 'th th-large',
    'mail': 'envelope', 'lock-keyhole': 'lock', 'key-round': 'keys', 'log-in': 'log-in', 'log-out': 'log-out',
    'settings': 'cog', 'sliders-horizontal': 'filter', 'rotate-cw': 'refresh repeat',
    'eye': 'eye-open', 'eye-off': 'eye-close', 'info': 'info-sign', 'circle-help': 'question-sign',
    'triangle-alert': 'warning-sign', 'link': 'link', 'paperclip': 'paperclip', 'folder-open': 'folder-open',
    'play': 'play', 'pause': 'pause', 'maximize': 'fullscreen', 'circle-dollar-sign': 'usd',
}
IONICONS = {
    'house': 'home ios-home', 'user-round': 'person ios-person', 'users': 'persons ios-people person-stalker',
    'calendar-days': 'calendar ios-calendar', 'clock-3': 'clock ios-clock',
    'settings': 'gear-a gear-b ios-gear', 'search': 'search ios-search',
    'chart-column': 'stats-bars', 'chart-pie': 'pie-graph', 'clipboard-check': 'clipboard',
    'school': 'university', 'mail': 'email ios-email',
    'file-text': 'document-text document', 'log-out': 'log-out', 'log-in': 'log-in',
    'chevron-down': 'chevron-down', 'chevron-left': 'chevron-left', 'chevron-right': 'chevron-right',
    'plus': 'plus', 'x': 'close', 'download': 'android-download', 'upload': 'android-upload',
}

def build():
    OUT.mkdir(parents=True, exist_ok=True)
    archive = ROOT / 'tmp/ui-refresh/lucide-static.tgz'
    if not archive.exists():
        archive.parent.mkdir(parents=True, exist_ok=True)
        archive.write_bytes(urlopen(f'https://registry.npmjs.org/lucide-static/-/lucide-static-{VERSION}.tgz', timeout=45).read())
    package = tarfile.open(fileobj=io.BytesIO(archive.read_bytes()), mode='r:gz')
    members = {m.name: m for m in package.getmembers()}
    css = ['/* Lucide '+VERSION+' (ISC/MIT). See LICENSE. Generated by tools/build-ui-icons.py. */',
           '@media screen { @supports (mask-image: url("")) or (-webkit-mask-image: url("")) {']
    selectors = []
    for icon, aliases in GROUPS.items():
        name = 'package/icons/'+icon+'.svg'
        if name not in members:
            raise RuntimeError('Missing Lucide icon: '+icon)
        svg = package.extractfile(members[name]).read().decode('utf-8')
        svg = svg[svg.index('<svg'):].strip()
        # The mask keeps source SVG geometry and a consistent 2px stroke.
        url = 'url("data:image/svg+xml,'+quote(svg, safe='')+'")'
        current = ['body.school-ui .fa.fa-'+a+'::before' for a in aliases.split()]
        current += ['body.school-ui .glyphicon.glyphicon-'+a+'::before' for a in GLYPHICONS.get(icon, '').split()]
        current += ['body.school-ui .ion.ion-'+a+'::before' for a in IONICONS.get(icon, '').split()]
        selectors.extend(current)
        css.append(','.join(current)+' { --school-icon: '+url+'; }')
    css.append(',\n'.join(selectors)+' { content: ""; display: inline-block; width: 1em; height: 1em; vertical-align: -.125em; background-color: currentColor; -webkit-mask: var(--school-icon) center / contain no-repeat; mask: var(--school-icon) center / contain no-repeat; }')
    css.append('} }\n')
    (OUT/'compat.css').write_text('\n'.join(css), encoding='utf-8')
    license_names = [n for n in members if n.lower().startswith('package/license')]
    (OUT/'LICENSE').write_bytes(package.extractfile(members[license_names[0]]).read())
    (OUT/'manifest.json').write_text(json.dumps({'library':'lucide-static','version':VERSION,'source':'https://lucide.dev','icons':GROUPS,'glyphicons':GLYPHICONS,'ionicons':IONICONS},indent=2)+'\n')
    print(f'Built {len(GROUPS)} icons, {len(selectors)} legacy aliases, {len((OUT/"compat.css").read_bytes())} bytes')

if __name__ == '__main__':
    build()
