#!/usr/bin/env python3
"""Sons da TV da Odontomari, sintetizados aqui mesmo (sem direitos autorais de terceiros).

  efeitos(modelo, total)  -> faixa de efeitos (sopro nas faixas, tique da contagem, batida macia) em float32
  musica(saida.mp3)       -> música ambiente calma (só acordes e baixo, sem notas de sino), ~3 min, emenda sem corte

Uso direto:  python3 gerador/som.py musica saida.mp3
"""
import subprocess, sys
import numpy as np

SR = 44100


def hz(m):
    return 440 * 2 ** ((m - 69) / 12)


def env(n, a, r):
    t = np.arange(n) / SR
    e = np.minimum(1, t / a) if a > 0 else np.ones(n)
    return e * np.exp(-t / r)


def reverb(x, dur=2.8, mix=0.35, seed=7):
    rng = np.random.default_rng(seed)
    n = int(dur * SR); t = np.arange(n) / SR
    ir = rng.standard_normal(n) * np.exp(-t / (dur / 5)); ir[:int(.01 * SR)] = 0
    ir /= np.sqrt((ir ** 2).sum())
    L = len(x) + n; N = 1 << (L - 1).bit_length()
    w = np.fft.irfft(np.fft.rfft(x, N) * np.fft.rfft(ir, N), N)[:L]
    y = np.zeros(L); y[:len(x)] = x * (1 - mix)
    return y + w * mix * 0.6


def sino(m, dur=1.6, vol=1.0):
    n = int(dur * SR); t = np.arange(n) / SR; f = hz(m)
    s = (np.sin(2 * np.pi * f * t) + .4 * np.sin(2 * np.pi * 2.76 * f * t) * np.exp(-t * 3)
         + .2 * np.sin(2 * np.pi * 5.4 * f * t) * np.exp(-t * 6))
    return vol * s * env(n, .003, .45)


def tique(m=79):
    """Tique curto e seco da contagem 3-2-1 (madeira, não sino)."""
    n = int(.12 * SR); t = np.arange(n) / SR
    return np.sin(2 * np.pi * hz(m) * t) * np.exp(-t / .012) * 0.45


def _passa_baixa(x, janela):
    k = np.ones(max(1, int(janela))) / max(1, int(janela))
    return np.convolve(x, k, mode='same')


def whoosh(dur=.75, vol=1.0, seed=1):
    """Sopro de ar acompanhando as faixas que cruzam a tela."""
    n = int(dur * SR); t = np.arange(n) / SR
    rng = np.random.default_rng(seed)
    ruido = rng.standard_normal(n)
    escuro, claro = _passa_baixa(ruido, 60), _passa_baixa(ruido, 12)
    p = t / dur
    brilho = np.sin(np.pi * p) ** 2                 # abre e fecha o "filtro"
    env = np.sin(np.pi * np.clip(p, 0, 1)) ** 1.5    # sobe e desce suave
    return vol * (escuro * (1 - brilho) + claro * brilho * 0.6) * env * 2.2


def pop(vol=1.0):
    """Batida macia e grave (carimbo, número que pousa): sem timbre de sino."""
    n = int(.35 * SR); t = np.arange(n) / SR
    f = 150 * np.exp(-t / .08) + 70
    fase = 2 * np.pi * np.cumsum(f) / SR
    return vol * np.sin(fase) * np.exp(-t / .09)


def efeitos(modelo, total, outro=2.4):
    """Momentos casados com gerar_video.py (versão 2). Sem sinos: sopros, tiques e batidas macias."""
    x = np.zeros(int((total + 1) * SR))

    def add(s, t0):
        i = int(t0 * SR); x[i:i + len(s)] += s[:len(x) - i]
    add(whoosh(.7, .8, seed=1), 0.0)                                    # faixas abrindo
    if modelo == 'mito_verdade':
        for i in range(3):
            add(tique(), 5.0 + i * 1.03)                                # 3, 2, 1
        add(pop(1.0), 8.5); add(whoosh(.4, .35, seed=2), 8.45)                   # carimbo MITO!/VERDADE!
    elif modelo == 'contagem':
        add(pop(.9), 2.5)                                               # número pousa
    add(whoosh(.7, .8, seed=3), total - outro - 0.35)                    # faixas indo para o logo
    y = reverb(x, 1.0, 0.15)[:int(total * SR)]
    return (y / np.max(np.abs(y)) * 0.45).astype(np.float32)


def musica(saida, seed=7):
    rng = np.random.default_rng(seed)
    beat = 60 / 66; bar = 4 * beat
    prog = [[53, 57, 60, 64], [55, 59, 62, 64], [52, 55, 59, 62], [45, 57, 60, 64]]  # Fmaj7 G6 Em7 Am7
    escala = [60, 62, 64, 67, 69, 72, 74, 76, 79]
    ciclo = len(prog) * 2 * bar; reps = 6; total = ciclo * reps
    out = np.zeros(int(total * SR) + int(6 * SR))

    def add(sig, t0):
        i = int(t0 * SR); out[i:i + len(sig)] += sig[:len(out) - i]
    for r in range(reps):
        for c, ac in enumerate(prog):
            t0 = r * ciclo + c * 2 * bar; n = int(2 * bar * SR + 2 * SR); t = np.arange(n) / SR
            pad = sum(np.sin(2 * np.pi * hz(m) * (1 + d) * t) for m in ac[1:] for d in (-.002, .002))
            e = np.minimum(1, t / 1.5) * np.clip((2 * bar + 1.5 - t) / 1.5, 0, 1)
            add(pad * e * 0.07, t0)
            b = np.sin(2 * np.pi * hz(ac[0] - 12) * t) * env(n, .05, 2.5)
            add(b * 0.18, t0); add(b * 0.12, t0 + bar)
    out = reverb(out)
    M = int(total * SR); y = out[:M].copy(); cauda = out[M:]; y[:len(cauda)] += cauda[:M]  # emenda sem corte
    y = (y / np.max(np.abs(y)) * 0.6).astype(np.float32)
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'f32le', '-ar', str(SR), '-ac', '1', '-i', '-',
                    '-c:a', 'libmp3lame', '-b:a', '128k', saida], input=y.tobytes(), check=True)


def poe_no_video(video, modelo, total, saida):
    """Junta a faixa de efeitos a um vídeo já pronto (sem refazer a imagem)."""
    y = efeitos(modelo, total)
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-i', video, '-f', 'f32le', '-ar', str(SR), '-ac', '1', '-i', '-',
                    '-map', '0:v', '-map', '1:a', '-c:v', 'copy', '-c:a', 'aac', '-b:a', '96k', '-shortest',
                    '-movflags', '+faststart', saida], input=y.tobytes(), check=True)


if __name__ == '__main__':
    if sys.argv[1] == 'musica':
        musica(sys.argv[2])
