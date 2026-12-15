#!/usr/bin/env python3
"""Импорт семантики из Excel-файла ТЗ в data/semantics.json.

    python3 tools/import_semantics.py "путь/к/SEO_..._semantika_TZ.xlsx"

Берётся лист «ТЗ 403»: адрес, родитель, H1, основной и дополнительные ключи, план H2, вопросы FAQ,
кандидаты на перелинковку, приоритет. Домен из адресов убирается, бренд в заголовках сайт подставляет сам.
Нужен пакет openpyxl (pip install openpyxl).
"""
import json, re, sys, os
import openpyxl

src = sys.argv[1]
out = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'data', 'semantics.json')
wb = openpyxl.load_workbook(src, read_only=True, data_only=True)
rows = list(wb['ТЗ 403'].iter_rows(values_only=True))
hdr = rows[0]
col = {name: i for i, name in enumerate(hdr)}

def path(u):
    if not u: return None
    return re.sub(r'^https?://[^/]+', '', str(u).strip())

def lines(v):
    return [x.strip() for x in str(v or '').split('\n') if x.strip()]

res = []
for r in rows[1:]:
    if not r[col['ID']]: continue
    plan = [re.sub(r'^H2:\s*', '', x) for x in lines(r[col['План H2 / содержание']])]
    res.append({
        'id': int(r[col['ID']]),
        'sec': r[col['Раздел']],
        'type': {'Коммерческая': 'commercial', 'Статья': 'article', 'Региональная': 'region'}.get(r[col['Тип']], 'commercial'),
        'prio': r[col['Приоритет']],
        'path': path(r[col['URL']]),
        'parent': path(r[col['Родительский URL']]),
        'h1': str(r[col['H1']]).strip(),
        'key': str(r[col['Основной ключ']] or '').strip(),
        'keys': lines(r[col['Доп. ключи']]),
        'plan': plan,
        'faq': lines(r[col['FAQ']]),
        'links': [path(x) for x in lines(r[col['Перелинковка (кандидаты)']])],
    })
with open(out, 'w', encoding='utf-8') as f:
    json.dump(res, f, ensure_ascii=False, separators=(',', ':'))
print(f'Записано страниц: {len(res)} → {os.path.normpath(out)}')
