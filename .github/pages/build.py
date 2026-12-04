"""Собирает сайт для GitHub Pages в папку _site.

На Pages нет PHP, поэтому send.php и конфиг не публикуются, форма
включается в демо-режим, а сверху добавляется плашка «учебный проект».
Использование: python3 .github/pages/build.py https://user.github.io/repo
"""
import shutil
import sys
from pathlib import Path
from urllib.parse import urlparse

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / '_site'
PUBLISH = ['index.html', '404.html', 'favicon.svg', 'css', 'js', 'img']


def replace_once(text, old, new):
    if text.count(old) != 1:
        sys.exit(f'Не найдено ровно одно вхождение: {old!r}')
    return text.replace(old, new)


def main():
    base_url = sys.argv[1].rstrip('/') + '/'
    base_path = urlparse(base_url).path or '/'

    if OUT.exists():
        shutil.rmtree(OUT)
    OUT.mkdir()
    for name in PUBLISH:
        src = ROOT / name
        if src.is_dir():
            shutil.copytree(src, OUT / name)
        else:
            shutil.copy2(src, OUT / name)
    shutil.copy2(ROOT / '.github/pages/demo.css', OUT / 'css/demo.css')
    shutil.copy2(ROOT / '.github/pages/demo.js', OUT / 'js/demo.js')

    index = OUT / 'index.html'
    html = index.read_text(encoding='utf-8')
    html = replace_once(html, '<html lang="ru">', '<html lang="ru" data-demo>')
    html = replace_once(html, '</head>', (
        f'  <link rel="canonical" href="{base_url}">\n'
        f'  <meta property="og:url" content="{base_url}">\n'
        f'  <meta property="og:image" content="{base_url}img/og.jpg">\n'
        '  <meta property="og:image:width" content="1200">\n'
        '  <meta property="og:image:height" content="630">\n'
        '  <link rel="stylesheet" href="css/demo.css">\n'
        '</head>'))
    html = replace_once(html, '</body>', '  <script src="js/demo.js"></script>\n</body>')
    index.write_text(html, encoding='utf-8')

    page404 = OUT / '404.html'
    page404.write_text(page404.read_text(encoding='utf-8').replace('{{BASE}}', base_path), encoding='utf-8')

    files = [p for p in OUT.rglob('*') if p.is_file()]
    size = sum(p.stat().st_size for p in files)
    print(f'Собрано: {len(files)} файлов, {size / 1024:.0f} КБ, адрес {base_url}')


if __name__ == '__main__':
    main()
