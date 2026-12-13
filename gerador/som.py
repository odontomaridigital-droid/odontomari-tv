#!/usr/bin/env python3
"""Sons da TV da Odontomari, sintetizados aqui mesmo (sem direitos autorais de terceiros).

  efeitos(modelo, total)  -> faixa de efeitos (tique da contagem, "plim" da resposta...) em float32
  musica(saida.mp3)       -> música ambiente calma, ~3 min, que emenda sem corte quando repete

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


def tique(m=84):
    n = int(.25 * SR); t = np.arange(n) / SR
    return np.sin(2 * np.pi * hz(m) * t) * np.exp(-t / .03) * 0.6


def efeitos(modelo, total, outro=2.4):
    """Momentos casados com gerar_video.py (versão 2)."""
    x = np.zeros(int((total + 1) * SR))

    def add(s, t0):
        i = int(t0 * SR); x[i:i + len(s)] += s[:len(x) - i]
    if modelo == 'mito_verdade':
        for i in range(3):
            add(tique(), 5.0 + i * 1.03)                        # 3, 2, 1
        add(sino(84) + sino(88, vol=.7) + sino(91, vol=.5), 8.5)  # carimbo MITO!/VERDADE!
    elif modelo == 'voce_sabia':
        add(sino(79, vol=.6) + sino(84, vol=.5), 0.45)           # etiqueta entrando
    elif modelo == 'contagem':
        add(sino(84, vol=.6) + sino(88, vol=.5) + sino(91, vol=.4), 2.5)  # número pousa
    add(sino(91, vol=.25) + sino(96, vol=.18), total - outro + 0.1)       # logo no encerramento
    y = reverb(x, 1.5, 0.25)[:int(total * SR)]
    return (y / np.max(np.abs(y)) * 0.5).astype(np.float32)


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
            add(pad * e * 0.05, t0)
            b = np.sin(2 * np.pi * hz(ac[0] - 12) * t) * env(n, .05, 2.5)
            add(b * 0.18, t0); add(b * 0.12, t0 + bar)
            if r > 0:
                notas = [s for s in escala if s % 12 in [x % 12 for x in ac] + [2, 7]]
                for k in range(8):
                    if rng.random() < 0.55:
                        m = rng.choice(notas); nn = int(2.5 * SR); tt = np.arange(nn) / SR
                        s = (np.sin(2 * np.pi * hz(m) * tt) + .25 * np.sin(2 * np.pi * 2 * hz(m) * tt)
                             + .08 * np.sin(2 * np.pi * 3.01 * hz(m) * tt)) * env(nn, .005, .7)
                        add(s * 0.09, t0 + k * beat + rng.random() * 0.02)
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
