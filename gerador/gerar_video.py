#!/usr/bin/env python3
"""Gera vídeos animados curtos para a TV da Odontomari — versão 2, com efeitos visuais e sonoros.

Uso:  python3 gerador/gerar_video.py especificacao.json saida.mp4 [--vertical]
  --vertical gera 1080x1920 (Reels/TikTok) com o texto reorganizado; sem a opção, 1280x720 (TV).

Modelos (campo "modelo" do JSON):
  mito_verdade  {"pergunta": "...", "resposta": "MITO"|"VERDADE", "explicacao": "..."}
  voce_sabia    {"titulo": "...", "texto": "...", "tag": "Você sabia?" (opcional), "duracao": 14.5 (opcional, segundos; mínimo 14.5)}
  contagem      {"evento": "o Natal", "data": "2026-12-25"}   -> "Faltam X dias para o Natal"
Limites para caber: pergunta/título até 90 caracteres, explicação/texto até 170.

Efeitos: entrada com faixas diagonais, fundo em movimento com partículas, texto palavra por
palavra, brilho passando no texto, anel de contagem, carimbo com tremor, flash e confete,
número rolando, barra de progresso e encerramento com o nome da Dra. e o Instagram da clínica.
Som (gerador/som.py): sopro nas faixas, tique na contagem 3-2-1 e batida macia na resposta/no número (sem sinos).
"""
import json, os, subprocess, sys, datetime, math, random
import numpy as np
import cv2
from PIL import Image, ImageDraw, ImageFont

AQUI = os.path.dirname(os.path.abspath(__file__))
W, H, FPS = 1280, 720, 30
RED, RED_D, INK, WHITE = (184, 18, 27), (110, 8, 14), (29, 29, 31), (255, 255, 255)
GRAY, LIGHT = (160, 160, 164), (246, 246, 247)
GREEN = (30, 140, 70)
INSTAGRAM = '@dramarinalvacordeiro'
CREME = (250, 243, 235)
GRAFITE = (30, 30, 33)
# Estilos do modelo voce_sabia (campo "estilo"; sem ele, escolhe um pelo título para variar a abertura)
ESTILOS = {
    'classico': dict(trans='faixas', fundo='claro', tit=INK, txt=(90, 90, 96), alinha='centro',
                     tag=(RED, WHITE), traco=RED, brilho=RED, barra=RED),
    'cortina':  dict(trans='cortina', fundo='vermelho', tit=WHITE, txt=(255, 228, 230), alinha='centro',
                     tag=(WHITE, RED), traco=WHITE, brilho=(255, 214, 160), barra=WHITE),
    'circulo':  dict(trans='circulo', fundo='grafite', tit=WHITE, txt=(205, 205, 211), alinha='centro',
                     tag=(RED, WHITE), traco=RED, brilho=(255, 120, 120), barra=RED),
    'subida':   dict(trans='subida', fundo='creme', tit=INK, txt=(100, 92, 88), alinha='esq',
                     tag=(RED, WHITE), traco=RED, brilho=RED, barra=RED),
}
ESTILO = ESTILOS['classico']
OUTRO = 2.4          # duração do encerramento com o logo
TRANS = 0.7          # duração das faixas de transição


# ---------------------------------------------------------------- utilidades
def cl(x):
    return min(max(x, 0.0), 1.0)


def out_cubic(x):
    x = cl(x); return 1 - (1 - x) ** 3


def out_back(x, s=1.7):
    x = cl(x); x -= 1; return 1 + (s + 1) * x ** 3 + s * x ** 2


def in_out(x):
    x = cl(x); return 3 * x * x - 2 * x * x * x


def janela(t, ini, dur=0.6, fim=None, saida=0.4):
    a = out_cubic((t - ini) / dur)
    if fim is not None:
        a *= 1 - out_cubic((t - fim) / saida)
    return a


def fonte(tam, peso=b'ExtraBold'):
    f = ImageFont.truetype(os.path.join(AQUI, 'Montserrat.ttf'), tam)
    try:
        f.set_variation_by_name(peso)
    except Exception:
        pass
    return f


def com_alpha(img, a):
    if a >= 0.999:
        return img
    arr = np.array(img)
    arr[..., 3] = (arr[..., 3].astype(np.float32) * a).astype(np.uint8)
    return Image.fromarray(arr)


def cola(base, el, cx, cy, alpha=1.0, escala=1.0, dy=0.0, dx=0.0):
    if alpha <= 0.01 or escala <= 0.01:
        return
    if abs(escala - 1) > 0.005:
        el = el.resize((max(1, int(el.width * escala)), max(1, int(el.height * escala))), Image.BILINEAR)
    el = com_alpha(el, alpha)
    base.alpha_composite(el, (int(cx - el.width / 2 + dx), int(cy - el.height / 2 + dy)))


def brilho(img, p, largura=0.10, forca=0.75):
    """Faixa de luz diagonal passando sobre a parte visível de img (p de 0 a 1)."""
    if p <= 0 or p >= 1:
        return img
    arr = np.array(img).astype(np.float32)
    h, w = arr.shape[:2]
    yy, xx = np.mgrid[0:h, 0:w].astype(np.float32)
    c = -0.3 * w + p * 1.6 * w
    band = np.exp(-(((xx + yy * 0.45) - c) / (w * largura)) ** 2) * forca
    a = arr[..., 3:4] / 255.0
    arr[..., :3] = arr[..., :3] + (255 - arr[..., :3]) * band[..., None] * a
    return Image.fromarray(np.clip(arr, 0, 255).astype(np.uint8))


def pilula(texto, tam, fundo, cor):
    f = fonte(tam, b'Bold')
    w = int(f.getlength(texto)) + tam * 2
    h = int(tam * 2.0)
    im = Image.new('RGBA', (w, h), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    d.rounded_rectangle((0, 0, w - 1, h - 1), radius=h // 2, fill=fundo)
    d.text((tam, h / 2), texto, font=f, fill=cor, anchor='lm')
    return im


# ------------------------------------------------------- texto em palavras
class Texto:
    """Texto quebrado em linhas; guarda cada palavra (para animar) e o bloco inteiro (para o brilho)."""

    def __init__(self, texto, tam, cor, largura, peso=b'ExtraBold', entre=1.18, max_linhas=4, sombra=False, alinha='centro'):
        while True:
            f = fonte(tam, peso)
            esp = f.getlength(' ') * 1.25
            larg = lambda ws: sum(f.getlength(w) for w in ws) + esp * (len(ws) - 1)
            linhas, atual = [], []
            for p in texto.split():
                if larg(atual + [p]) <= largura or not atual:
                    atual.append(p)
                else:
                    linhas.append(atual); atual = [p]
            if atual:
                linhas.append(atual)
            if len(linhas) <= max_linhas or tam <= 22:
                break
            tam = int(tam * 0.9)
        self.tam, alt = tam, int(tam * entre)
        self.w, self.h = largura, alt * len(linhas) + tam // 3
        self.bloco = Image.new('RGBA', (self.w, self.h), (0, 0, 0, 0))
        self.palavras, self.linhas = [], []
        pad = 8
        for i, ln in enumerate(linhas):
            x = (largura - larg(ln)) / 2 if alinha == 'centro' else 10
            self.linhas.append([])
            for p in ln:
                pw = int(f.getlength(p)) + 2 * pad
                im = Image.new('RGBA', (pw, alt + tam // 3 + 2 * pad), (0, 0, 0, 0))
                d = ImageDraw.Draw(im)
                if sombra:
                    d.text((pad + 2, pad + 3), p, font=f, fill=(0, 0, 0, 70))
                d.text((pad, pad), p, font=f, fill=cor)
                self.palavras.append((im, x - pad, i * alt - pad))
                self.linhas[-1].append(len(self.palavras) - 1)
                self.bloco.alpha_composite(im, (int(x - pad), int(i * alt - pad)) if x - pad >= 0 else (0, int(i * alt - pad)))
                x += f.getlength(p) + esp

    def palavra_a_palavra(self, base, cx, cy, t, ini, passo=0.07, dur=0.5, alpha=1.0, dy_extra=0.0):
        x0, y0 = cx - self.w / 2, cy - self.h / 2 + dy_extra
        for k, (im, x, y) in enumerate(self.palavras):
            p = (t - ini - k * passo) / dur
            if p <= 0:
                continue
            a = out_cubic(p) * alpha
            sub = (1 - out_back(p, 2.2)) * 38
            el = com_alpha(im, a)
            base.alpha_composite(el, (int(x0 + x), int(y0 + y + sub)))

    def linha_a_linha(self, base, cx, cy, t, ini, passo=0.22, dur=0.6, alpha=1.0):
        x0, y0 = cx - self.w / 2, cy - self.h / 2
        for i, idx in enumerate(self.linhas):
            p = (t - ini - i * passo) / dur
            if p <= 0:
                continue
            a = out_cubic(p) * alpha
            sub = (1 - out_cubic(p)) * 26
            for k in idx:
                im, x, y = self.palavras[k]
                base.alpha_composite(com_alpha(im, a), (int(x0 + x), int(y0 + y + sub)))

    def fim_entrada(self, ini, passo=0.07, dur=0.5):
        return ini + passo * len(self.palavras) + dur


# ------------------------------------------------------------ fundos vivos
class Fundo:
    def __init__(self, tipo, seed=7):
        self.tipo = tipo
        BW, BH = W + 240, H + 160
        if tipo == 'vermelho':
            yy, xx = np.mgrid[0:BH, 0:BW].astype(np.float32)
            r = np.sqrt(((xx - BW * 0.5) / BW) ** 2 + ((yy - BH * 0.4) / BH) ** 2) * 1.6
            r = np.clip(r, 0, 1)[..., None]
            a, b = np.array(RED, np.float32), np.array(RED_D, np.float32)
            img = (a * (1 - r) + b * r).astype(np.uint8)
            deco = np.zeros_like(img)
            cv2.circle(deco, (int(BW * 0.88), int(BH * 0.16)), 230, (255, 255, 255), -1, cv2.LINE_AA)
            cv2.circle(deco, (int(BW * 0.08), int(BH * 0.92)), 170, (255, 255, 255), -1, cv2.LINE_AA)
            cv2.circle(deco, (int(BW * 0.18), int(BH * 0.18)), 60, (255, 255, 255), 3, cv2.LINE_AA)
            self.big = cv2.addWeighted(img, 1, deco, 0.06, 0)
            cor_part, alfa_part = (255, 255, 255), (40, 110)
        elif tipo == 'grafite':
            yy, xx = np.mgrid[0:BH, 0:BW].astype(np.float32)
            r = np.sqrt(((xx - BW * 0.5) / BW) ** 2 + ((yy - BH * 0.45) / BH) ** 2) * 1.5
            r = np.clip(r, 0, 1)[..., None]
            a, b = np.array((62, 62, 68), np.float32), np.array((20, 20, 23), np.float32)
            img = (a * (1 - r) + b * r).astype(np.uint8)
            deco = np.zeros_like(img)
            cv2.circle(deco, (int(BW * 0.9), int(BH * 0.14)), 240, (255, 255, 255), 3, cv2.LINE_AA)
            cv2.circle(deco, (int(BW * 0.1), int(BH * 0.9)), 160, (255, 255, 255), 3, cv2.LINE_AA)
            self.big = cv2.addWeighted(img, 1, deco, 0.10, 0)
            cor_part, alfa_part = (255, 255, 255), (30, 90)
        else:
            base = CREME if tipo == 'creme' else LIGHT
            img = np.full((BH, BW, 3), base, np.uint8)
            deco = np.zeros_like(img)
            cv2.circle(deco, (int(BW * 0.92), int(BH * 0.12)), 260, (255, 255, 255), -1, cv2.LINE_AA)
            cv2.circle(deco, (int(BW * 0.05), int(BH * 0.95)), 200, (255, 255, 255), -1, cv2.LINE_AA)
            self.big = cv2.subtract(img, (deco * 0.03).astype(np.uint8))
            cor_part, alfa_part = RED, (25, 60)
        rnd = random.Random(seed)
        self.parts = []
        for _ in range(26 if not VERT else 60):
            r = rnd.choice([4, 6, 9, 14, 22])
            spr = np.zeros((r * 4, r * 4), np.uint8)
            cv2.circle(spr, (r * 2, r * 2), r, 255, -1, cv2.LINE_AA)
            spr = cv2.GaussianBlur(spr, (0, 0), r * 0.35 + 0.5)
            a = rnd.randint(*alfa_part) / 255.0
            rgba = np.zeros((r * 4, r * 4, 4), np.uint8)
            rgba[..., :3] = cor_part
            rgba[..., 3] = (spr * a).astype(np.uint8)
            self.parts.append((Image.fromarray(rgba), rnd.uniform(0, W), rnd.uniform(0, H),
                               rnd.uniform(12, 45), rnd.uniform(0, 6.28), rnd.uniform(8, 30)))

    def quadro(self, t):
        ox = int(120 + 90 * math.sin(t * 0.33))
        oy = int(80 + 55 * math.cos(t * 0.27))
        base = Image.fromarray(self.big[oy:oy + H, ox:ox + W]).convert('RGBA')
        for spr, x, y, vel, fase, amp in self.parts:
            yy = (y - vel * t) % (H + 120) - 60
            xx = x + amp * math.sin(t * 0.8 + fase)
            base.alpha_composite(spr, (int(xx), int(yy)))
        return base


# --------------------------------------------------------------- confete
class Confete:
    def __init__(self, t0, cx, cy, cores, n=70, seed=3, forca=1.0):
        rnd = random.Random(seed)
        self.t0, self.ps = t0, []
        for _ in range(n):
            ang = rnd.uniform(0, 2 * math.pi)
            v = rnd.uniform(250, 720) * forca
            self.ps.append((cx, cy, math.cos(ang) * v, math.sin(ang) * v - 260, rnd.choice(cores),
                            rnd.uniform(7, 15), rnd.uniform(4, 8), rnd.uniform(0, 6.28), rnd.uniform(-9, 9)))

    def desenha(self, base, t):
        dt = t - self.t0
        if dt <= 0 or dt > 2.6:
            return
        d = ImageDraw.Draw(base)
        fade = 1 - cl((dt - 1.6) / 1.0)
        for x, y, vx, vy, cor, a, b, rot, vr in self.ps:
            arr = 1.0 / (1 + 1.4 * dt)          # arrasto do ar
            px = x + vx * dt * arr
            py = y + vy * dt * arr + 420 * dt * dt
            r = rot + vr * dt
            ca, sa = math.cos(r), math.sin(r)
            esc = fade
            pts = [(px + (ca * ux - sa * uy) * esc, py + (sa * ux + ca * uy) * esc)
                   for ux, uy in ((-a, -b), (a, -b), (a, b), (-a, b))]
            d.polygon(pts, fill=cor + (int(255 * fade),))


# ----------------------------------------------------- pós-efeitos (numpy)
def faixas(frame, p):
    """Faixas diagonais (vermelho escuro, cinza, vermelho). p: 0 fora à esquerda, 1 cobrindo tudo, 2 fora à direita."""
    if p <= 0 or p >= 2:
        return frame
    cores = [(RED_D[2], RED_D[1], RED_D[0]), (GRAY[2], GRAY[1], GRAY[0]), (RED[2], RED[1], RED[0])]
    inc, larg = 260, W + 2 * 260
    for i, cor in enumerate(cores):
        if p <= 1:
            x0 = -larg + in_out((p - i * 0.12) / 0.76) * larg
        else:
            x0 = in_out((p - 1 - (2 - i) * 0.12) / 0.76) * larg
        if x0 <= -larg + 1 or x0 >= W + inc:
            continue
        pts = np.array([[x0 + inc, 0], [x0 + inc + larg, 0], [x0 + larg, H], [x0, H]], np.int32)
        cv2.fillPoly(frame, [pts], cor, cv2.LINE_AA)
    return frame


def transicao(frame, p):
    """Passagem de cena conforme o estilo. p: 0 fora, 1 cobrindo tudo, 2 fora do outro lado."""
    t = ESTILO['trans']
    if t == 'faixas':
        return faixas(frame, p)
    if p <= 0 or p >= 2:
        return frame
    bgr = lambda c: (c[2], c[1], c[0])
    if t == 'cortina':
        for i, cor in enumerate([RED_D, RED]):
            if p <= 1:
                x0 = -W + in_out((p - i * 0.10) / 0.80) * W
            else:
                x0 = in_out((p - 1 - (1 - i) * 0.10) / 0.80) * W
            if x0 <= -W + 1 or x0 >= W:
                continue
            cv2.rectangle(frame, (int(x0), 0), (int(x0) + W, H), bgr(cor), -1)
            cv2.rectangle(frame, (int(x0) + W - 14, 0), (int(x0) + W, H), bgr(WHITE), -1)
    elif t == 'circulo':
        R = math.hypot(W, H) / 2 + 40
        mask = np.zeros((H, W), np.uint8)
        if p <= 1:
            cv2.circle(mask, (W // 2, H // 2), int(R * in_out(p)), 255, -1, cv2.LINE_AA)
        else:
            mask[:] = 255
            cv2.circle(mask, (W // 2, H // 2), int(R * in_out(p - 1)), 0, -1, cv2.LINE_AA)
        a = (mask.astype(np.float32) / 255.0)[..., None]
        cor = np.array(bgr(RED), np.float32)
        frame[:] = (frame * (1 - a) + cor * a).astype(np.uint8)
        # aro branco fino na borda do círculo
        r = int(R * in_out(p if p <= 1 else p - 1))
        if 0 < r < R:
            cv2.circle(frame, (W // 2, H // 2), r, bgr(WHITE), 6, cv2.LINE_AA)
    elif t == 'subida':
        for i, cor in enumerate([RED_D, GRAY, RED]):
            if p <= 1:
                y0 = H - in_out((p - i * 0.12) / 0.76) * H
                if y0 < H:
                    cv2.rectangle(frame, (0, int(y0)), (W, H), bgr(cor), -1)
            else:
                yb = H - in_out((p - 1 - (2 - i) * 0.12) / 0.76) * H
                if yb > 0:
                    cv2.rectangle(frame, (0, 0), (W, int(yb)), bgr(cor), -1)
    return frame


def escolhe_estilo(spec):
    """Define o estilo visual. Sem o campo "estilo", varia pelo título (assim os vídeos não saem iguais)."""
    global ESTILO
    nome = spec.get('estilo')
    if nome not in ESTILOS:
        nome = 'classico'
        if spec.get('modelo') == 'voce_sabia':
            ordem = ['classico', 'cortina', 'circulo', 'subida']
            nome = ordem[sum(map(ord, spec.get('titulo', ''))) % len(ordem)]
    ESTILO = ESTILOS[nome]
    return nome


def tremor(frame, forca):
    if forca <= 0.3:
        return frame
    dx, dy = random.uniform(-forca, forca), random.uniform(-forca, forca)
    M = np.float32([[1, 0, dx], [0, 1, dy]])
    return cv2.warpAffine(frame, M, (W, H), borderMode=cv2.BORDER_REPLICATE)


def flash(frame, a):
    if a <= 0.01:
        return frame
    return cv2.addWeighted(frame, 1 - a, np.full_like(frame, 255), a, 0)


def anel(base, cx, cy, raio, frac, cor, esp=12, trilho=(255, 255, 255, 60)):
    """Anel de progresso suave (desenhado em 2x e reduzido)."""
    s = 2
    tam = (raio + esp) * 2 * s + 8
    im = Image.new('RGBA', (tam, tam), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    c = tam / 2
    bb = (c - raio * s, c - raio * s, c + raio * s, c + raio * s)
    d.ellipse(bb, outline=trilho, width=esp * s)
    if frac > 0.001:
        d.arc(bb, -90, -90 + 360 * frac, fill=cor, width=esp * s)
    im = im.resize((tam // s, tam // s), Image.LANCZOS)
    base.alpha_composite(im, (int(cx - im.width / 2), int(cy - im.height / 2)))


# ------------------------------------------------------------- encerramento
_OUTRO = {}
VERT = False


def formato(vertical):
    """Escolhe o tamanho do vídeo: vertical 1080x1920 ou horizontal 1280x720."""
    global W, H, VERT
    VERT = bool(vertical)
    W, H = (1080, 1920) if VERT else (1280, 720)
    _OUTRO.clear()


def outro_quadro(t_rel):
    if 'fundo' not in _OUTRO:
        _OUTRO['fundo'] = Fundo('claro', seed=11)
        w, h = (980, 290) if VERT else (820, 230)
        cartao = Image.new('RGBA', (w, h), (0, 0, 0, 0))
        d = ImageDraw.Draw(cartao)
        d.rounded_rectangle((0, 0, w - 1, h - 1), 32, fill=(255, 255, 255, 255))
        d.text((w / 2, h * .36), 'Dra. Marinalva Cordeiro', font=fonte(62 if VERT else 52), fill=INK, anchor='mm')
        d.text((w / 2, h * .69), 'Cirurgiã-dentista | CRO-SP 108.613', font=fonte(40 if VERT else 34, b'Medium'), fill=INK, anchor='mm')
        _OUTRO['cartao'] = cartao
        _OUTRO['insta'] = pilula(INSTAGRAM, 26 if not VERT else 36, RED + (255,), WHITE)
    base = _OUTRO['fundo'].quadro(t_rel + 3)
    c = _OUTRO['cartao']
    e = out_back((t_rel - 0.05) / 0.6, 1.6)
    img = brilho(c, (t_rel - 0.8) / 0.9, 0.12, 0.6)
    cola(base, img, W / 2, H / 2 - 40, janela(t_rel, 0.0, 0.3), escala=0.6 + 0.4 * e)
    cola(base, _OUTRO['insta'], W / 2, H / 2 + c.height / 2 + 10, janela(t_rel, 0.7, 0.5),
         dy=(1 - out_back((t_rel - 0.7) / 0.5)) * 30)
    return base


# ------------------------------------------------------------------ modelos
def cenas_mito(spec):
    resp = spec['resposta'].strip().upper()
    certo = resp == 'VERDADE'
    cor_resp = GREEN if certo else RED
    v = VERT
    tag = pilula('MITO OU VERDADE?', 30 if not v else 40, (255, 255, 255, 255), RED)
    perg = Texto(spec['pergunta'], 62 if not v else 76, WHITE, 1080 if not v else 920, max_linhas=3 if not v else 5, sombra=True)
    num = {n: Texto(str(n), 150 if not v else 210, WHITE, 300 if not v else 400).bloco for n in (3, 2, 1)}
    selo = pilula(resp + '!', 92 if not v else 112, (255, 255, 255, 255), cor_resp)
    expl = Texto(spec['explicacao'], 40 if not v else 50, WHITE, 1040 if not v else 920, peso=b'Medium', max_linhas=4 if not v else 6, sombra=True)
    y_tag, y_perg0, sobe_px, y_ring, y_selo, y_expl = (110, 300, 135, 545, 350, 455) if not v else (260, 760, 160, 1300, 930, 1080)
    r_ring, tam_ring = (108, 300) if not v else (150, 420)
    total = 17.0
    T_RESP = 8.5
    conf = Confete(T_RESP + 0.15, W / 2, y_selo,
                   [(255, 255, 255), (255, 210, 80), (120, 220, 140)] if certo else [(255, 255, 255), (255, 170, 170), (60, 0, 0)],
                   n=80)
    fim_perg = perg.fim_entrada(0.9)

    def quadro(t, base, post):
        cola(base, tag, W / 2, y_tag, janela(t, 0.45, 0.5, fim=8.2, saida=0.3), dy=(1 - out_back((t - 0.45) / 0.55)) * -70)
        sobe = out_cubic((t - 8.2) / 0.6)
        y_perg = y_perg0 - sobe_px * sobe
        a_perg = 1 - out_cubic((t - 15.0) / 0.4)
        if t < fim_perg:
            perg.palavra_a_palavra(base, W / 2, y_perg, t, 0.9, alpha=a_perg)
        else:
            cola(base, brilho(perg.bloco, (t - 3.6) / 1.1), W / 2, y_perg, a_perg)
        # contagem 3-2-1 com anel
        if 4.7 < t < 8.35:
            a_ring = janela(t, 4.7, 0.3, fim=8.0, saida=0.3)
            frac = 1 - cl((t - 5.0) / 3.1)
            ring_img = Image.new('RGBA', (tam_ring, tam_ring), (0, 0, 0, 0))
            anel(ring_img, tam_ring // 2, tam_ring // 2, r_ring, frac, (255, 255, 255, 255))
            cola(base, ring_img, W / 2, y_ring, a_ring)
            for i, n in enumerate((3, 2, 1)):
                ini = 5.0 + i * 1.03
                a = janela(t, ini, 0.18, fim=ini + 0.85, saida=0.2)
                cola(base, num[n], W / 2, y_ring + 3, a, escala=0.55 + 0.45 * out_back((t - ini) / 0.35, 2.4))
        # resposta
        if t >= T_RESP:
            conf.desenha(base, t)                    # confete por trás do carimbo
            e = out_back((t - T_RESP) / 0.45, 2.0)
            s = selo if t < 12.0 else brilho(selo, (t - 12.0) / 0.9)
            cola(base, s, W / 2, y_selo, janela(t, T_RESP, 0.12, fim=15.0), escala=2.3 - 1.3 * e)
        expl.linha_a_linha(base, W / 2, y_expl + expl.h / 2, t, 9.7, alpha=1 - out_cubic((t - 15.0) / 0.4))
        post['flash'] = 0.55 * (1 - cl((t - T_RESP - 0.12) / 0.25)) if t >= T_RESP + 0.12 else 0
        post['tremor'] = 14 * (1 - cl((t - T_RESP - 0.15) / 0.4)) if t >= T_RESP + 0.15 else 0
    return total, Fundo('vermelho'), quadro, WHITE


def cenas_sabia(spec):
    v = VERT
    E = ESTILO
    esq = E['alinha'] == 'esq'
    tag = pilula(spec.get('tag') or 'VOCÊ SABIA?', 30 if not v else 40, E['tag'][0] + (255,), E['tag'][1])
    tit = Texto(spec['titulo'], 66 if not v else 84, E['tit'], 1100 if not v else 920, max_linhas=3 if not v else 5,
                alinha=E['alinha'])
    txt = Texto(spec['texto'], 40 if not v else 50, E['txt'], 1040 if not v else 920, peso=b'Medium',
                max_linhas=4 if not v else 6, alinha=E['alinha'])
    total = max(14.5, float(spec.get('duracao', 14.5)))   # 'duracao' (s) opcional: alonga a cena do texto
    topo = (H - (tit.h + 60 + txt.h)) / 2 + 40
    y_tag = 105 if not v else topo - 120
    y_tit = topo + tit.h / 2
    y_linha = topo + tit.h + 18
    y_txt = y_linha + 32 + txt.h / 2
    fim_tit = tit.fim_entrada(0.8)
    fim_cena = total - OUTRO - 0.5
    x_esq = (W - tit.w) / 2 + 10          # borda esquerda do texto (estilo alinhado à esquerda)
    x_tag = x_esq + tag.width / 2 if esq else W / 2

    def quadro(t, base, post):
        a_out = 1 - out_cubic((t - fim_cena) / 0.4)
        cola(base, tag, x_tag, y_tag, janela(t, 0.4, 0.5) * a_out, dx=(1 - out_back((t - 0.4) / 0.6, 1.8)) * -700)
        if t < fim_tit:
            tit.palavra_a_palavra(base, W / 2, y_tit, t, 0.8, alpha=a_out)
        else:
            cola(base, tit.bloco, W / 2, y_tit, a_out)
        # traço que se desenha sob o título
        L = 220 * out_cubic((t - fim_tit + 0.2) / 0.7)
        if L > 2 and a_out > 0.01:
            d = ImageDraw.Draw(base)
            xa = x_esq if esq else W / 2 - L / 2
            d.rounded_rectangle((xa, y_linha, xa + L, y_linha + 8), 4, fill=E['traco'] + (int(255 * a_out),))
            if esq:   # barra vertical vermelha ao lado do bloco de texto
                h_barra = (y_txt + txt.h / 2 - (y_tit - tit.h / 2)) * out_cubic((t - 0.9) / 0.9)
                d.rounded_rectangle((x_esq - 38, y_tit - tit.h / 2, x_esq - 28, y_tit - tit.h / 2 + h_barra), 5,
                                    fill=RED + (int(255 * a_out),))
        txt.linha_a_linha(base, W / 2, y_txt, t, fim_tit + 0.3, alpha=a_out)
        # brilho passando no título
        p = (t - (fim_tit + 2.6)) / 1.0
        if 0 < p < 1 and a_out > 0.5:
            arr = np.array(tit.bloco).astype(np.float32)
            h, w = arr.shape[:2]
            yy, xx = np.mgrid[0:h, 0:w].astype(np.float32)
            c = -0.3 * w + p * 1.6 * w
            band = np.exp(-(((xx + yy * 0.45) - c) / (w * 0.09)) ** 2)[..., None]
            arr[..., :3] = arr[..., :3] * (1 - band) + np.array(E['brilho'], np.float32) * band
            cola(base, Image.fromarray(arr.astype(np.uint8)), W / 2, y_tit, a_out)
    return total, Fundo(E['fundo']), quadro, E['barra']


def cenas_contagem(spec):
    hoje = datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=-3))).date()
    dias = (datetime.date.fromisoformat(spec['data']) - hoje).days
    if dias < 1:
        raise SystemExit('contagem: a data precisa ser no futuro')
    v = VERT
    topo = Texto('Faltam' if dias > 1 else 'Falta', 54 if not v else 70, WHITE, 900, peso=b'SemiBold', sombra=True)
    unid = Texto(('dia para ' if dias == 1 else 'dias para ') + spec['evento'], 56 if not v else 72, WHITE, 1100 if not v else 920, max_linhas=2 if not v else 3, sombra=True)
    tam_n = 230 if not v else 340
    y_topo, y_num, y_unid = (165, 360, 548) if not v else (640, 930, 1260)
    numeros = {}
    total = 10.5
    T_POUSO = 2.5
    conf = Confete(T_POUSO, W / 2, y_num, [(255, 255, 255), (255, 210, 80), (255, 160, 160)], n=90, seed=5)
    fim_cena = total - OUTRO - 0.5

    def num_img(n):
        if n not in numeros:
            numeros[n] = Texto(str(n), tam_n, WHITE, 900 if not v else 960, sombra=True).bloco
        return numeros[n]

    def quadro(t, base, post):
        a_out = 1 - out_cubic((t - fim_cena) / 0.4)
        topo.palavra_a_palavra(base, W / 2, y_topo, t, 0.3, alpha=a_out)
        # número rolando: cada valor novo sobe de baixo
        if t >= 0.6:
            prog = in_out((t - 0.6) / (T_POUSO - 0.6))
            v = dias * prog
            if t >= T_POUSO:
                conf.desenha(base, t)
            n = dias if prog >= 1 else int(round(v))
            troca = (v + 0.5) % 1.0 if prog < 1 else 1.0     # 0 logo após mudar de número
            dy = -40 * (1 - out_cubic(troca / 0.5)) if prog < 1 else 0
            pulso = 1 + 0.18 * (1 - out_cubic((t - T_POUSO) / 0.5)) if t >= T_POUSO else 1
            img = num_img(n)
            if t > 4.2:
                img = brilho(img, (t - 4.2) / 0.9)
            cola(base, img, W / 2, y_num, a_out, escala=pulso, dy=-dy)
            if t >= T_POUSO:
                rr = 150 + 260 * out_cubic((t - T_POUSO) / 0.7)
                aa = 1 - cl((t - T_POUSO) / 0.7)
                if aa > 0.02:
                    ring = Image.new('RGBA', (int(rr * 2 + 40),) * 2, (0, 0, 0, 0))
                    anel(ring, ring.width / 2, ring.height / 2, int(rr), 1.0, (255, 255, 255, int(200 * aa)), esp=6,
                         trilho=(0, 0, 0, 0))
                    base.alpha_composite(ring, (int(W / 2 - ring.width / 2), int(y_num - ring.height / 2)))
        unid.palavra_a_palavra(base, W / 2, y_unid, t, T_POUSO + 0.1, alpha=a_out)
        post['flash'] = 0.3 * (1 - cl((t - T_POUSO) / 0.25)) if t >= T_POUSO else 0
    return total, Fundo('vermelho', seed=9), quadro, WHITE


MODELOS = {'mito_verdade': cenas_mito, 'voce_sabia': cenas_sabia, 'contagem': cenas_contagem}


def renderiza(spec, t_unico=None):
    """Gera os quadros. Com t_unico, devolve só o quadro daquele instante (para conferir)."""
    escolhe_estilo(spec)
    total, fundo, quadro, cor_barra = MODELOS[spec['modelo']](spec)
    t_outro = total - OUTRO
    tempos = [t_unico] if t_unico is not None else [i / FPS for i in range(int(total * FPS))]
    for t in tempos:
        post = {}
        if t < t_outro - TRANS * 0.5:  # troca de cena no meio das faixas
            base = fundo.quadro(t)
            quadro(t, base, post)
            barra = cor_barra
        else:
            base = outro_quadro(t - (t_outro - TRANS * 0.5))
            barra = RED
        frame = cv2.cvtColor(np.array(base), cv2.COLOR_RGBA2BGR)
        frame = tremor(frame, post.get('tremor', 0))
        frame = flash(frame, post.get('flash', 0))
        # barra de progresso
        cv2.rectangle(frame, (0, H - 6), (int(W * t / total), H), (barra[2], barra[1], barra[0]), -1)
        # faixas: abertura e passagem para o encerramento
        frame = transicao(frame, 1 + t / TRANS)
        frame = transicao(frame, 2 * (t - (t_outro - TRANS)) / TRANS)
        yield frame


def gerar(spec, saida):
    cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-f', 'rawvideo', '-pix_fmt', 'bgr24', '-s', f'{W}x{H}', '-r', str(FPS),
           '-i', '-', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '21', '-pix_fmt', 'yuv420p',
           '-movflags', '+faststart', saida]
    p = subprocess.Popen(cmd, stdin=subprocess.PIPE)
    random.seed(1)
    for frame in renderiza(spec):
        p.stdin.write(frame.tobytes())
    p.stdin.close()
    if p.wait() != 0:
        raise SystemExit('ffmpeg falhou')
    # efeitos sonoros (sintetizados em gerador/som.py)
    sys.path.insert(0, AQUI)
    import som
    escolhe_estilo(spec)
    total = MODELOS[spec['modelo']](spec)[0]
    os.replace(saida, saida + '.mudo.mp4')
    try:
        som.poe_no_video(saida + '.mudo.mp4', spec['modelo'], total, saida)
    finally:
        if os.path.exists(saida + '.mudo.mp4'):
            os.remove(saida + '.mudo.mp4')


if __name__ == '__main__':
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    formato('--vertical' in sys.argv)
    gerar(json.load(open(args[0], encoding='utf-8')), args[1])
    print('ok', args[1], os.path.getsize(args[1]), 'bytes')
