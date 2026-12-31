<?php
/* Mostra, só para quem entrou com a senha da pasta, o vídeo do Muse que espera aprovação (ou já aprovado). */
$usuario = $_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
if ($usuario === '') { http_response_code(403); exit; }
require __DIR__ . '/_social.php';

$d = $_GET['d'] ?? ''; $n = $_GET['n'] ?? '';
if (!soc_nome_valido($n) || !in_array($d, ['entrada', 'publicar'], true)) { http_response_code(400); exit; }
$arq = soc_raiz() . ($d === 'entrada' ? "/entrada/$n.mp4" : "/publicar/vertical/$n.mp4");
if (!is_file($arq)) { http_response_code(404); exit; }

$tam = filesize($arq); $ini = 0; $fim = $tam - 1;
header('Content-Type: video/mp4'); header('Accept-Ranges: bytes'); header('Cache-Control: private, max-age=604800'); header('X-Content-Type-Options: nosniff');
if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
  if ($m[1] !== '') $ini = (int)$m[1];
  if ($m[2] !== '') $fim = min((int)$m[2], $tam - 1);
  if ($m[1] === '' && $m[2] !== '') { $ini = max(0, $tam - (int)$m[2]); $fim = $tam - 1; }
  if ($ini > $fim || $ini >= $tam) { http_response_code(416); header("Content-Range: bytes */$tam"); exit; }
  http_response_code(206); header("Content-Range: bytes $ini-$fim/$tam");
}
header('Content-Length: ' . ($fim - $ini + 1));
$h = fopen($arq, 'rb'); fseek($h, $ini); $resta = $fim - $ini + 1;
while ($resta > 0 && !feof($h)) { $b = fread($h, min(65536, $resta)); echo $b; $resta -= strlen($b); }
fclose($h);
