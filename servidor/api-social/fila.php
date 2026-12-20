<?php
/* GET /api-social/fila.php
   Lista os posts APROVADOS pela Dra. Marinalva, prontos para publicar (formato vertical 1080x1920).
   Cabeçalho obrigatório: X-Chave. */
require __DIR__ . '/_comum.php';
exige_metodo('GET');
exige_chave();

$dir = SOCIAL . '/publicar/vertical';
$base = url_base();
$posts = [];
foreach (glob($dir . '/*.mp4') ?: [] as $v) {
  $nome = basename($v, '.mp4');
  if (!nome_valido($nome)) continue;
  $t = $dir . '/' . $nome . '.txt';
  $leg = is_file($t) ? trim((string)file_get_contents($t)) : '';
  $posts[] = [
    'id' => $nome,
    'data_publicacao' => substr($nome, 0, 10),
    'fixo' => e_fixo($nome),
    'tem_legenda' => $leg !== '',
    'legenda' => $leg,
    'url_video' => $base . '/baixar.php?arquivo=' . rawurlencode($nome . '.mp4'),
    'url_legenda' => $leg !== '' ? $base . '/baixar.php?arquivo=' . rawurlencode($nome . '.txt') : null,
    'tamanho' => filesize($v),
    'sha256' => hash_file('sha256', $v),
  ];
}
usort($posts, function ($a, $b) { return strcmp($a['id'], $b['id']); });
responde(200, ['ok' => true, 'gerado_em' => date('c'), 'total' => count($posts), 'posts' => $posts]);
