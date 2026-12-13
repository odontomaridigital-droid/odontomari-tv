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
