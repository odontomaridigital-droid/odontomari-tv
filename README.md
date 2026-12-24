# odontomari-tv

Conteúdo da TV da sala de espera da Odontomari (tv.odontomari.com.br).

- `index.html` – a página da TV (cópia da que está no cPanel, em /home1/odontomari/tv).
- `conteudo.json` – cards automáticos (curiosidades, quiz, pets, agenda). A TV lê este arquivo direto do GitHub a cada 5 minutos.
  - `de` / `ate`: período em que o card aparece (AAAA-MM-DD).
  - `saude: true` só aparece com `aprovado: true` (aprovação da Dra. Marinalva).
  - `aguardando_aprovacao`: itens de saúde que ainda não foram aprovados; não aparecem na tela.
- `listar.php` – lista os vídeos e imagens das pastas do cPanel.
- `midia/` – backup dos vídeos, imagens e fotos que estão no cPanel, e da página antiga.
- `videos-auto/` – vídeos animados curtos feitos pelo robô com `gerador/gerar_video.py` (modelos: mito_verdade, voce_sabia, contagem; versão 2 com efeitos: faixas de transição, texto palavra por palavra, brilho, confete, contagem com anel e encerramento com logo e Instagram). A TV toca esses vídeos pelo jsDelivr, com o endereço fixado no commit. Desde 13/12 os vídeos têm efeitos sonoros (`gerador/som.py`).
- `audio/musica-ambiente.mp3` – música ambiente da TV, criada pelo robô (sem direitos autorais de terceiros). Volume em `CONFIG.volumeMusica` no `index.html`.

## Música de fundo (playlist)

A TV toca todas as músicas (mp3) da pasta `musicas/` do cPanel (`/home1/odontomari/tv/musicas`), em ordem
sorteada, trocando ao fim de cada uma. A lista vem de `musicas.php`.

**Banda do cPanel:** para não estourar o limite mensal, a TV toca vídeos, imagens e músicas pelo jsDelivr
(cópia do GitHub) sempre que o arquivo existe no GitHub com o mesmo nome: `videos/` -> `midia/videos/`,
`imagens/` -> `midia/imagens/`, `musicas/` -> `audio/musicas/`. Arquivo que só está no cPanel continua vindo de lá.
Ao subir música ou vídeo novo no cPanel, suba também a cópia no GitHub (arquivo de até 20 MB).
O `index.html` e o `.htaccess` vão para o cPanel pelo Deploy do Git Version Control (`.cpanel.yml`).

**Renovação a cada 15 dias** (feita pelo Claude a pedido do dono, pelo navegador do app no computador dele):
1. Entrar no cPanel (o dono digita usuário e senha).
2. No Pixabay (pixabay.com/music), escolher 6 músicas instrumentais e calmas (violão, piano suave, bossa nova,
   jazz tranquilo, café/lounge), sem voz, sem sinos e sem clima de festa. Só Licença de Conteúdo Pixabay.
3. Baixar cada mp3 no navegador e subir para `tv/musicas/` (UAPI Fileman/upload_files), com nome
   `titulo-autor.mp3` (minúsculas, sem acento).
4. Apagar as 6 músicas mais antigas da pasta (ficam sempre 12) e conferir na TV que a playlist toca e troca.
