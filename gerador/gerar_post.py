#!/usr/bin/env python3
"""Gera post de feed do Instagram da Odontomari (carrossel ou imagem única), 1080x1350 em JPG.

Uso:  python3 gerador/gerar_post.py especificacao.json social-posts/NOME
Gera NOME-1.jpg, NOME-2.jpg, ... e NOME-previa.jpg (todos lado a lado, para a aprovação).

Especificação: {"tag": "Você sabia?", "slides": [{"titulo": "...", "texto": "..."}, ...]}
De 1 a 6 slides. O primeiro é a capa. Título até 70 caracteres e texto até 180.
"""
import json, os, sys
from PIL import Image, ImageDraw, ImageFont

AQUI = os.path.dirname(os.path.abspath(__file__))
W, H = 1080, 1350
RED, INK, WHITE, CREME, CINZA = (184, 18, 27), (29, 29, 31), (255, 255, 255), (250, 243, 235), (90, 90, 96)


def fonte(tam, peso=b'ExtraBold'):
    f = ImageFont.truetype(os.path.join(AQUI, 'Montserrat.ttf'), tam)
    f.set_variation_by_name(peso)
    return f


def linhas(d, texto, f, largura):
    out, atual = [], ''
    for p in texto.split():
        t = (atual + ' ' + p).strip()
        if d.textlength(t, font=f) <= largura or not atual:
            atual = t
        else:
            out.append(atual); atual = p
    return out + ([atual] if atual else [])


def slide(tag, s, i, n):
    capa = i == 0
    fundo, cor_t, cor_x = (RED, WHITE, (255, 228, 230)) if capa else (CREME, INK, CINZA)
    img = Image.new('RGB', (W, H), fundo)
    d = ImageDraw.Draw(img)
    ft = fonte(34, b'Bold')
    lt = d.textlength(tag, font=ft)
    d.rounded_rectangle((90, 100, 90 + lt + 56, 170), 35, fill=WHITE if capa else RED)
    d.text((118, 135), tag, font=ft, fill=RED if capa else WHITE, anchor='lm')
    if n > 1:
        d.text((W - 90, 135), f'{i + 1}/{n}', font=ft, fill=cor_x, anchor='rm')
    tam_t = 88 if capa else 70
    bt = linhas(d, s['titulo'], fonte(tam_t), W - 180)
    bx = linhas(d, s.get('texto', ''), fonte(48, b'SemiBold'), W - 180)
    alt = len(bt) * tam_t * 1.18 + (50 + len(bx) * 68 if bx else 0)
    if alt > 790:
        sys.exit(f'slide {i + 1}: texto grande demais')
    y = 230 + (840 - alt) / 2
    for l in bt:
        d.text((90, y), l, font=fonte(tam_t), fill=cor_t); y += tam_t * 1.18
    y += 50
    for l in bx:
        d.text((90, y), l, font=fonte(48, b'SemiBold'), fill=cor_x); y += 68
    # rodapé: logo sobre cartão branco, nome e CRO
    d.rectangle((0, H - 200, W, H), fill=WHITE)
    logo = Image.open(os.path.join(AQUI, 'logo.png')).convert('RGBA')
    logo.thumbnail((300, 140))
    img.paste(logo, (90, H - 100 - logo.height // 2), logo)
    d.text((W - 90, H - 120), 'Dra. Marinalva Cordeiro', font=fonte(32, b'Bold'), fill=INK, anchor='rm')
    d.text((W - 90, H - 76), 'CRO-SP 108.613 · Americana-SP', font=fonte(26, b'SemiBold'), fill=CINZA, anchor='rm')
    return img


def main(spec, base):
    e = json.load(open(spec, encoding='utf-8'))
    n = len(e['slides'])
    if not 1 <= n <= 6:
        sys.exit('use de 1 a 6 slides')
    imgs = [slide(e['tag'], s, i, n) for i, s in enumerate(e['slides'])]
    for i, im in enumerate(imgs, 1):
        im.save(f'{base}-{i}.jpg', quality=92)
    col = 1 if n == 1 else 2
    lin = (n + col - 1) // col
    p = Image.new('RGB', (col * 540 + (col + 1) * 16, lin * 675 + (lin + 1) * 16), (60, 60, 64))
    for i, im in enumerate(imgs):
        p.paste(im.resize((540, 675)), (16 + (i % col) * 556, 16 + (i // col) * 691))
    p.save(f'{base}-previa.jpg', quality=88)
    print(f'{n} slide(s) e prévia em {base}-*.jpg')


if __name__ == '__main__':
    main(*sys.argv[1:3])
