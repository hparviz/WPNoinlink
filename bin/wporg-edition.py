#!/usr/bin/env python3
"""Turn a copy of the plugin into the WordPress.org edition.

WordPress.org does not allow "wp" in a plugin's name or slug, and the text domain must
match the slug. So the WordPress.org edition is called "Noinlink" (slug and text domain
"noinlink"), while the GitHub edition stays "WPNoinlink". Settings, option names and
admin page slugs are left alone, so both editions share the same settings.

Usage: python3 bin/wporg-edition.py <plugin-folder> [<folder for the .po files>]
The self-updater must already be removed from the folder. The .po files are for "Import Translations"
on translate.wordpress.org.
"""
import json
import os
import re
import struct
import sys

OLD, NEW = 'wpnoinlink', 'noinlink'
BRAND_OLD, BRAND_NEW = 'WPNoinlink', 'Noinlink'

# 'wpnoinlink' that is NOT the text domain: admin page slug, admin-bar node ids, export marker.
KEEP = re.compile(r"(=>\s*|'manage_options',\s*)'wpnoinlink'")
# Brand name in text, but not inside URLs such as github.com/hparviz/WPNoinlink, and not where the
# changelog names the other edition: "GitHub (WPNoinlink)".
BRAND = re.compile(r'(?<!GitHub \()(?<![/\w.-])WPNoinlink(?![\w/])')


def brand(text):
    return BRAND.sub(BRAND_NEW, text)


def code(text):
    marked = KEEP.sub(lambda m: m.group(1) + "'__KEEP_SLUG__'", text)
    marked = marked.replace("'%s'" % OLD, "'%s'" % NEW)
    marked = marked.replace('languages/%s-' % OLD, 'languages/%s-' % NEW)
    marked = marked.replace("'~%s-[a-zA-Z_]+-~', '%s-'" % (OLD, OLD), "'~%s-[a-zA-Z_]+-~', '%s-'" % (NEW, NEW))
    marked = re.sub(r'(Text Domain:\s*)%s' % OLD, r'\g<1>' + NEW, marked)
    return brand(marked).replace("'__KEEP_SLUG__'", "'%s'" % OLD)


def po_unquote(s):
    return json.loads(s)


def read_po(path):
    """Minimal .po reader for the files this project generates."""
    entries, cur, key = [], {}, None
    for line in open(path, encoding='utf-8').read().split('\n') + ['']:
        line = line.strip()
        if not line:
            if cur:
                entries.append(cur)
            cur, key = {}, None
            continue
        if line.startswith('#'):
            continue
        m = re.match(r'^(msgctxt|msgid_plural|msgid|msgstr(?:\[\d+\])?)\s+(".*")$', line)
        if m:
            key = m.group(1)
            cur[key] = po_unquote(m.group(2))
        elif line.startswith('"') and key:
            cur[key] += po_unquote(line)
    return entries


def write_mo(entries, path):
    pairs = []
    for e in entries:
        mid = e.get('msgid', '')
        if 'msgctxt' in e:
            mid = e['msgctxt'] + '\x04' + mid
        if 'msgid_plural' in e:
            mid += '\x00' + e['msgid_plural']
            strs, i = [], 0
            while 'msgstr[%d]' % i in e:
                strs.append(e['msgstr[%d]' % i])
                i += 1
            msg = '\x00'.join(strs)
        else:
            msg = e.get('msgstr', '')
        if mid and not msg.replace('\x00', ''):
            continue
        pairs.append((mid.encode('utf-8'), msg.encode('utf-8')))
    pairs.sort()
    n = len(pairs)
    ids = b''.join(k + b'\x00' for k, _ in pairs)
    strs = b''.join(v + b'\x00' for _, v in pairs)
    o_tab = 28
    t_tab = o_tab + n * 8
    data = t_tab + n * 8
    otable, ttable, off = [], [], 0
    for k, _ in pairs:
        otable += [len(k), data + off]
        off += len(k) + 1
    off2 = 0
    for _, v in pairs:
        ttable += [len(v), data + len(ids) + off2]
        off2 += len(v) + 1
    out = struct.pack('<7I', 0x950412de, 0, n, o_tab, t_tab, 0, 0)
    out += struct.pack('<%dI' % (2 * n), *otable) + struct.pack('<%dI' % (2 * n), *ttable) + ids + strs
    open(path, 'wb').write(out)


def main(root, po_dir=''):
    for base, _, files in os.walk(root):
        for f in files:
            p = os.path.join(base, f)
            if f.endswith(('.php', '.js')):
                s = open(p, encoding='utf-8').read()
                open(p, 'w', encoding='utf-8').write(code(s))
            elif f in ('readme.txt',) or f.endswith('.html'):
                s = open(p, encoding='utf-8').read()
                open(p, 'w', encoding='utf-8').write(brand(s))

    lang = os.path.join(root, 'languages')
    for f in sorted(os.listdir(lang)):
        p = os.path.join(lang, f)
        nf = f.replace(OLD, NEW, 1)
        if f.endswith(('.po', '.pot')):
            s = brand(open(p, encoding='utf-8').read()).replace('X-Domain: %s' % OLD, 'X-Domain: %s' % NEW)
            s = s.replace('%s.php' % OLD, '%s.php' % NEW)
            os.remove(p)
            open(os.path.join(lang, nf), 'w', encoding='utf-8').write(s)
        elif f.endswith('.json'):
            d = json.loads(brand(open(p, encoding='utf-8').read()))
            d['domain'] = NEW
            d['locale_data'] = {NEW: d['locale_data'][OLD]}
            d['locale_data'][NEW]['']['domain'] = NEW
            os.remove(p)
            open(os.path.join(lang, nf), 'w', encoding='utf-8').write(json.dumps(d, ensure_ascii=False))
        elif f.endswith('.mo'):
            os.remove(p)
    # WordPress.org hands out translations through translate.wordpress.org, so this edition
    # ships only the .pot template: no .po, .mo or .json translation files.
    for f in os.listdir(lang):
        if po_dir and f.endswith('.po'):
            os.replace(os.path.join(lang, f), os.path.join(po_dir, f))
        elif not f.endswith('.pot'):
            os.remove(os.path.join(lang, f))

    os.rename(os.path.join(root, '%s.php' % OLD), os.path.join(root, '%s.php' % NEW))


if __name__ == '__main__':
    main(*sys.argv[1:3])
