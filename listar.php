<?php
// Lista automaticamente os vídeos e imagens das pastas "videos" e "imagens".
// Basta subir os arquivos pelo cPanel: a tela encontra sozinha.
// A ordem segue o nome do arquivo (use 01-..., 02-... para controlar).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$pastas = ['videos' => ['mp4', 'webm'], 'imagens' => ['jpg', 'jpeg', 'png', 'webp']];
$saida = [];
foreach ($pastas as $pasta => $tipos) {
  foreach (glob(__DIR__ . "/$pasta/*") ?: [] as $arq) {
    $ext = strtolower(pathinfo($arq, PATHINFO_EXTENSION));
    if (is_file($arq) && in_array($ext, $tipos)) {
      $saida[] = ['tipo' => $pasta === 'videos' ? 'video' : 'imagem',
                  'src'  => $pasta . '/' . rawurlencode(basename($arq))];
    }
  }
}
echo json_encode($saida, JSON_UNESCAPED_SLASHES);
