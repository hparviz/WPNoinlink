#!/usr/bin/env python3
"""Write the sections of README.md from docs/guide.html, so both always say the same.

Usage: python3 bin/readme-from-guide.py [--check]
Everything before "## فهرست" and from "## برای توسعه‌دهندگان" on is written by hand and stays.
"""
import re
import sys
from html import escape
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
VOID = {'img', 'br', 'meta', 'link', 'input', 'hr'}
# Drawn examples of the guide, as pictures. Key: id of the section or heading before it.
DRAWN = {
    'how': ('docs/images/01-how-flow.png', 'مسیر کشف تا Not indexed'),
    'settings': ('docs/images/04-plugins.webp', 'لینک تنظیمات زیر نام افزونه در فهرست افزونه‌ها'),
    'verify': ('docs/images/09-verify.png', 'کادر قرمز دور لینک‌های تبدیل‌شده'),
    'gsc': ('docs/images/10-gsc-trend.png', 'روند مورد انتظار در سرچ کنسول'),
    'adminbar': ('docs/images/13-admin-bar.png', 'شمارنده لینک‌های پنهان در نوار مدیریت'),
}

# More pictures for the README, at the end of the part with this heading.
MORE = {
    '## ۰. ': ('docs/images/02-before-after.png', 'لینک قبل و بعد از تبدیل', 760),
    '#### هر چیزی در کدام تب است؟': ('docs/images/00-settings.webp', 'صفحه تنظیمات WPNoinlink', 760),
    '### ۹-۶) ': ('docs/images/14-editor.png', 'کلید مخفی کردن لینک در ویرایشگر', 760),
    '#### بروزرسانی\n': ('docs/images/16-updates.webp', 'کارت بروزرسانی خودکار با دکمه همین حالا بررسی کن', 300),
}


class Node:
    def __init__(self, tag, attrs=()):
        self.tag, self.attrs, self.kids = tag, dict(attrs), []

    def has(self, name):
        return name in (self.attrs.get('class') or '').split()

    def text(self):
        return ''.join(k if isinstance(k, str) else k.text() for k in self.kids)


class Tree(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.stack = [Node('root')]

    def handle_starttag(self, tag, attrs):
        node = Node(tag, attrs)
        self.stack[-1].kids.append(node)
        if tag not in VOID:
            self.stack.append(node)

    def handle_endtag(self, tag):
        if tag in VOID:
            return
        assert self.stack[-1].tag == tag, f'<{self.stack[-1].tag}> is closed by </{tag}>, line {self.getpos()[0]}'
        self.stack.pop()

    def handle_data(self, data):
        self.stack[-1].kids.append(data)


here = ''
drawn = set()


def picture(src, alt, width=760):
    return f'<p align="center"><img src="{src}" alt="{escape(alt)}" width="{width}"></p>'


def inline(node):
    out = ''
    for k in node.kids:
        if isinstance(k, str):
            out += re.sub(r'([*_|<>\[\]])', r'\\\1', re.sub(r'\s+', ' ', k))
        elif k.tag == 'code':
            out += '`' + k.text().replace('|', '\\|') + '`'
        elif k.tag in ('b', 'strong'):
            # Inside words and next to Persian punctuation ** is not always bold on GitHub.
            out += '<b>' + inline(k) + '</b>'
        elif k.tag == 'a':
            href = k.attrs.get('href', '')
            out += f'[{inline(k)}]({href})' if href else inline(k)
        elif k.tag == 'br':
            out += '<br>'
        elif k.tag == 'u':
            out += '<ins>' + inline(k) + '</ins>'
        else:
            out += inline(k)
    return out.strip() if node.tag in ('p', 'li', 'td', 'th', 'h2', 'h3', 'h4', 'summary') else out


def drawing():
    if here not in DRAWN or here in drawn:
        return []
    drawn.add(here)
    return [picture(*DRAWN[here])]


def items(node):
    out = []
    n = 0
    for li in node.kids:
        if isinstance(li, str):
            continue
        n += 1
        mark = f'{n}. ' if node.tag == 'ol' else '- '
        out.append(mark + inline(li))
    return '\n'.join(out)


def table(node):
    rows = [[inline(c) for c in r.kids if not isinstance(c, str)] for r in node.kids if not isinstance(r, str)]
    line = ['| ' + ' | '.join(r) + ' |' for r in rows]
    line.insert(1, '|' + '---|' * len(rows[0]))
    return '\n'.join(line)


def blocks(node):
    global here
    out, run = [], Node('p')

    def flush():
        nonlocal run
        text = inline(run)
        if text:
            out.append(text)
        run = Node('p')

    for k in node.kids:
        if isinstance(k, str) or k.tag in ('b', 'code', 'a', 'br', 'u', 'small', 'span'):
            if not isinstance(k, str) and k.has('lbl'):
                flush()
                out.append('<b>' + inline(k).strip() + ':</b>')
            else:
                run.kids.append(k)
            continue
        flush()
        if k.attrs.get('id'):
            here = k.attrs['id']
        anchor = f'<a id="{k.attrs["id"]}"></a>\n\n' if k.attrs.get('id') else ''
        if k.tag == 'nav':
            continue
        if k.has('win') or k.has('flow') or k.has('chart'):
            out += drawing()
        elif k.tag == 'section':
            out.append('---\n\n' + anchor.strip())
            out += blocks(k)
        elif k.has('step-h'):
            num, title = [c for c in k.kids if not isinstance(c, str)]
            num = num.text().strip()
            out.append('## ' + (f'{num}. ' if num != '؟' else '') + inline(title))
        elif k.tag in ('h3', 'h4'):
            out.append(anchor + ('### ' if k.tag == 'h3' else '#### ') + inline(k))
        elif k.tag == 'p':
            out.append(inline(k))
        elif k.tag in ('ul', 'ol'):
            out.append(items(k))
        elif k.tag == 'table':
            out.append(table(k))
        elif k.tag == 'pre':
            out.append('<div dir="ltr">\n\n```html\n' + k.text().strip('\n') + '\n```\n\n</div>')
        elif k.tag == 'img':
            small = re.search(r'max-width:(\d+)px', k.attrs.get('style', ''))
            out.append(picture('docs/' + k.attrs['src'], k.attrs['alt'], small[1] if small else 760))
        elif k.tag == 'details':
            head = next(c for c in k.kids if not isinstance(c, str) and c.tag == 'summary')
            rest = Node('div')
            rest.kids = [c for c in k.kids if c is not head]
            out.append('<details>\n<summary><b>' + escape(head.text()) + '</b></summary>\n\n' + '\n\n'.join(blocks(rest)) + '\n</details>')
        elif k.has('note'):
            text = blocks(k)
            # The title of a note is a <b> without a space after it.
            text[0] = re.sub(r'^(<b>[^<]*[^<.:؛،!؟ ])</b>(?=\S)', r'\1:</b> ', text[0])
            icon = '⚠️' if k.has('warn') else '❌' if k.has('bad') else '✅'
            out.append('> ' + icon + ' ' + '\n\n'.join(text).replace('\n', '\n> '))
        elif k.tag == 'div':
            out += blocks(k)
        else:
            raise SystemExit(f'Unknown element <{k.tag}> in the guide')
    flush()
    return out


def main():
    guide = (ROOT / 'docs/guide.html').read_text(encoding='utf-8')
    body = guide[guide.index('<section id="how"'):guide.rindex('</section>') + len('</section>')]
    tree = Tree()
    tree.feed(re.sub(r'<!--.*?-->', '', body, flags=re.S))
    assert len(tree.stack) == 1
    text = '\n\n'.join(blocks(tree.stack[0]))
    for head, image in MORE.items():
        start = text.index('\n' + head) + 1
        end = re.compile(r'\n\n(?:---\n|<a id=|#{2,4} )').search(text, start).start()
        text = text[:end] + '\n\n' + picture(*image) + text[end:]
    toc = []
    for m in re.finditer(r'<a id="([\w-]+)"></a>\n\n(##|###) (.+)', text):
        toc.append(('  ' if m[2] == '###' else '') + f'- [{m[3]}](#{m[1]})')
    toc += ['- [برای توسعه‌دهندگان](#developers)', '- [سازنده](#author)']
    ids = set(re.findall(r'<a id="([\w-]+)"', text))
    lost = {h for h in re.findall(r'\]\(#([\w-]+)\)', text)} - ids
    assert not lost, f'Links without a target: {lost}'
    path = ROOT / 'README.md'
    old = path.read_text(encoding='utf-8')
    new = (old[:old.index('## فهرست')] + '## فهرست\n\n' + '\n'.join(toc) + '\n\n' + text + '\n\n---\n\n'
           + old[re.search(r'(<a id="developers"></a>\n\n)?## برای توسعه‌دهندگان', old).start():])
    if '--check' in sys.argv:
        if new != old:
            raise SystemExit('README.md is not up to date: run python3 bin/readme-from-guide.py')
        return
    path.write_text(new, encoding='utf-8')


main()
