<?php
// Lista as músicas de fundo da pasta "musicas" (mp3). Basta subir arquivos lá pelo cPanel:
// a TV encontra sozinha e toca todas, em ordem sorteada, trocando de música ao fim de cada uma.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$saida = [];
foreach (glob(__DIR__ . '/musicas/*') ?: [] as $arq) {
  if (is_file($arq) && strtolower(pathinfo($arq, PATHINFO_EXTENSION)) === 'mp3') {
    $saida[] = 'musicas/' . rawurlencode(basename($arq));
  }
}
echo json_encode($saida, JSON_UNESCAPED_SLASHES);
