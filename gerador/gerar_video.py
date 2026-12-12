#!/usr/bin/env python3
"""Gera vídeos animados curtos (sem áudio) para a TV da Odontomari.

Uso:  python3 gerador/gerar_video.py especificacao.json saida.mp4

Modelos (campo "modelo" do JSON):
  mito_verdade  {"pergunta": "...", "resposta": "MITO"|"VERDADE", "explicacao": "..."}
  voce_sabia    {"titulo": "...", "texto": "...", "tag": "Você sabia?" (opcional)}
  contagem      {"evento": "o Natal", "data": "2026-12-25"}   -> "Faltam X dias para o Natal"
Limites para caber: pergunta/título até 90 caracteres, explicação/texto até 170.
"""
import json, os, subprocess, sys, datetime
import numpy as np
import cv2
from PIL import Image, ImageDraw, ImageFont

AQUI = os.path.dirname(os.path.abspath(__file__))
W, H, FPS = 1280, 720, 30
RED, RED_D, INK, WHITE = (184, 18, 27), (110, 8, 14), (29, 29, 31), (255, 255, 255)


def fonte(tam, peso=b'ExtraBold'):
    f = ImageFont.truetype(os.path.join(AQUI, 'Montserrat.ttf'), tam)
    try:
        f.set_variation_by_name(peso)
    except Exception:
        pass
    return f


def quebra(texto, f, largura):
    linhas, atual = [], ''
    for p in texto.split():
        t = (atual + ' ' + p).strip()
        if f.getlength(t) <= largura or not atual:
            atual = t
        else:
            linhas.append(atual); atual = p
    if atual:
        linhas.append(atual)
    return linhas


def bloco(texto, tam, cor, largura, peso=b'ExtraBold', alinhar='center', entre=1.18, max_linhas=4):
    """Desenha um bloco de texto num RGBA do tamanho certo; reduz a fonte se passar de max_linhas."""
    while True:
        f = fonte(tam, peso)
        linhas = quebra(texto, f, largura)
        if len(linhas) <= max_linhas or tam <= 22:
            break
        tam = int(tam * 0.9)
    alt = int(tam * entre)
    im = Image.new('RGBA', (largura, alt * len(linhas) + tam // 3), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    for i, l in enumerate(linhas):
        x = {'center': (largura - f.getlength(l)) / 2, 'left': 0}[alinhar]
        d.text((x, i * alt), l, font=f, fill=cor)
    return im


def pilula(texto, tam, fundo, cor):
    f = fonte(tam, b'Bold')
    w = int(f.getlength(texto)) + tam * 2
    h = int(tam * 2.0)
    im = Image.new('RGBA', (w, h), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    d.rounded_rectangle((0, 0, w - 1, h - 1), radius=h // 2, fill=fundo)
    d.text((tam, h / 2), texto, font=f, fill=cor, anchor='lm')
    return im


def fundo_vermelho():
    yy, xx = np.mgrid[0:H, 0:W].astype(np.float32)
    r = np.sqrt(((xx - W * 0.5) / W) ** 2 + ((yy - H * 0.4) / H) ** 2) * 1.6
    r = np.clip(r, 0, 1)[..., None]
    a, b = np.array(RED, np.float32), np.array(RED_D, np.float32)
    img = (a * (1 - r) + b * r).astype(np.uint8)
    # círculos suaves de decoração
    deco = np.zeros_like(img)
    cv2.circle(deco, (int(W * 0.9), int(H * 0.15)), 220, (255, 255, 255), -1, cv2.LINE_AA)
    cv2.circle(deco, (int(W * 0.06), int(H * 0.95)), 160, (255, 255, 255), -1, cv2.LINE_AA)
    return cv2.addWeighted(img, 1, deco, 0.06, 0)


def fundo_claro():
    img = np.full((H, W, 3), (246, 246, 247), np.uint8)
    cv2.rectangle(img, (0, H - 14), (W, H), RED, -1)
    return img


def suave(x):  # easeOutCubic com corte 0..1
    x = min(max(x, 0.0), 1.0)
    return 1 - (1 - x) ** 3


def janela(t, ini, dur=0.6, fim=None, saida=0.4):
    """opacidade 0..1: entra em ini, sai em fim."""
    a = suave((t - ini) / dur)
    if fim is not None:
        a *= 1 - suave((t - fim) / saida)
    return a


def cola(base, el, cx, cy, alpha=1.0, escala=1.0, dy=0.0):
    if alpha <= 0.01 or escala <= 0.01:
        return
    if abs(escala - 1) > 0.005:
        el = el.resize((max(1, int(el.width * escala)), max(1, int(el.height * escala))), Image.LANCZOS)
    if alpha < 0.999:
        el = el.copy(); el.putalpha(el.getchannel('A').point(lambda v: int(v * alpha)))
    base.alpha_composite(el, (int(cx - el.width / 2), int(cy - el.height / 2 + dy)))


def assinatura(claro):
    logo = Image.open(os.path.join(AQUI, 'logo.png')).convert('RGBA')
    logo = logo.resize((int(logo.width * 230 / logo.height), 230), Image.LANCZOS)
    cartao = Image.new('RGBA', (logo.width + 60, logo.height + 50), (0, 0, 0, 0))
    ImageDraw.Draw(cartao).rounded_rectangle((0, 0, cartao.width - 1, cartao.height - 1), 28, fill=(255, 255, 255, 255))
    cartao.alpha_composite(logo, (30, 25))
    return cartao


def cenas_mito(spec):
    resp = spec['resposta'].strip().upper()
    certo = resp == 'VERDADE'
    tag = pilula('MITO OU VERDADE?', 30, (255, 255, 255, 255), RED)
    perg = bloco(spec['pergunta'], 62, WHITE, 1080, max_linhas=3)
    num = {n: bloco(str(n), 190, WHITE, 300) for n in (3, 2, 1)}
    selo = pilula(resp + '!', 92, (255, 255, 255, 255), (30, 130, 60) if certo else RED)
    expl = bloco(spec['explicacao'], 40, WHITE, 1040, peso=b'Medium', max_linhas=4)
    ass = assinatura(False)
    total = 17.0

    def quadro(t, base):
        cola(base, tag, W / 2, 120, janela(t, 0.2, fim=8.3, saida=0.3), dy=(1 - janela(t, 0.2)) * -40)
        y_perg = 300 - 120 * suave((t - 8.4) / 0.6)
        cola(base, perg, W / 2, y_perg, janela(t, 0.8, 0.8, fim=15.6), dy=(1 - janela(t, 0.8, 0.8)) * 40)
        for i, n in enumerate((3, 2, 1)):
            ini = 5.0 + i * 1.1
            a = janela(t, ini, 0.25, fim=ini + 0.8, saida=0.25)
            cola(base, num[n], W / 2, 540, a, escala=1.3 - 0.3 * suave((t - ini) / 0.4))
        ss = suave((t - 8.6) / 0.35)
        cola(base, selo, W / 2, 345, janela(t, 8.6, 0.3, fim=15.6), escala=1.6 - 0.6 * ss)
        cola(base, expl, W / 2, 445 + expl.height / 2, janela(t, 9.6, 0.8, fim=15.6), dy=(1 - janela(t, 9.6, 0.8)) * 30)
        cola(base, ass, W / 2, H / 2, janela(t, 15.8, 0.6), escala=0.9 + 0.1 * suave((t - 15.8) / 0.6))
    return total, fundo_vermelho(), quadro


def cenas_sabia(spec):
    tag = pilula(spec.get('tag') or 'VOCÊ SABIA?', 30, RED, WHITE)
    tit = bloco(spec['titulo'], 66, INK, 1100, max_linhas=3)
    txt = bloco(spec['texto'], 40, (90, 90, 96), 1040, peso=b'Medium', max_linhas=4)
    ass = assinatura(True)
    total = 14.0
    topo = (H - (tit.height + 40 + txt.height)) / 2 + 35
    y0 = topo + tit.height / 2

    def quadro(t, base):
        cola(base, tag, W / 2, 110, janela(t, 0.2, fim=12.4), dy=(1 - janela(t, 0.2)) * -40)
        cola(base, tit, W / 2, y0, janela(t, 0.7, 0.8, fim=12.4), dy=(1 - janela(t, 0.7, 0.8)) * 40)
        cola(base, txt, W / 2, y0 + tit.height / 2 + txt.height / 2 + 40, janela(t, 2.6, 0.9, fim=12.4), dy=(1 - janela(t, 2.6, 0.9)) * 30)
        cola(base, ass, W / 2, H / 2, janela(t, 12.7, 0.6), escala=0.9 + 0.1 * suave((t - 12.7) / 0.6))
    return total, fundo_claro(), quadro


def cenas_contagem(spec):
    hoje = datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=-3))).date()
    dias = (datetime.date.fromisoformat(spec['data']) - hoje).days
    if dias < 1:
        raise SystemExit('contagem: a data precisa ser no futuro')
    topo = bloco('Faltam', 54, WHITE, 900, peso=b'SemiBold')
    unid = bloco('dia para ' + spec['evento'] if dias == 1 else 'dias para ' + spec['evento'], 56, WHITE, 1100, max_linhas=2)
    ass = assinatura(False)
    total = 10.0

    def quadro(t, base):
        cola(base, topo, W / 2, 170, janela(t, 0.2, fim=8.4), dy=(1 - janela(t, 0.2)) * -30)
        n = int(round(dias * suave((t - 0.6) / 1.8)))
        numero = bloco(str(max(n, 0)), 230, WHITE, 900)
        cola(base, numero, W / 2, 360, janela(t, 0.5, 0.4, fim=8.4))
        cola(base, unid, W / 2, 545, janela(t, 2.3, 0.7, fim=8.4), dy=(1 - janela(t, 2.3, 0.7)) * 30)
        cola(base, ass, W / 2, H / 2, janela(t, 8.6, 0.6), escala=0.9 + 0.1 * suave((t - 8.6) / 0.6))
    return total, fundo_vermelho(), quadro


MODELOS = {'mito_verdade': cenas_mito, 'voce_sabia': cenas_sabia, 'contagem': cenas_contagem}


def gerar(spec, saida):
    total, fundo, quadro = MODELOS[spec['modelo']](spec)
    fundo_rgba = Image.fromarray(fundo).convert('RGBA')
    cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-s', f'{W}x{H}', '-r', str(FPS),
           '-i', '-', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p',
           '-movflags', '+faststart', saida]
    p = subprocess.Popen(cmd, stdin=subprocess.PIPE)
    for i in range(int(total * FPS)):
        base = fundo_rgba.copy()
        quadro(i / FPS, base)
        p.stdin.write(base.convert('RGB').tobytes())
    p.stdin.close()
    if p.wait() != 0:
        raise SystemExit('ffmpeg falhou')


if __name__ == '__main__':
    gerar(json.load(open(sys.argv[1], encoding='utf-8')), sys.argv[2])
    print('ok', sys.argv[2], os.path.getsize(sys.argv[2]), 'bytes')
