<?php
/* API de publicação social da Odontomari (Muse).
   Funções comuns. Este arquivo não abre direto pela internet (.htaccess bloqueia nomes com "_").
   Todos os endereços exigem a chave no cabeçalho X-Chave. */

const SOCIAL = '/home1/odontomari/tv/social';
const ARQ_CHAVE = '/home1/odontomari/social-chave.json';   // fora das pastas do site

function responde($cod, $dados) {
  http_response_code($cod);
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  header('X-Content-Type-Options: nosniff');
  echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
  exit;
}

function exige_metodo($m) {
  if ($_SERVER['REQUEST_METHOD'] !== $m) {
    header('Allow: ' . $m);
    responde(405, ['ok' => false, 'erro' => "use o método $m neste endereço"]);
  }
}

function exige_chave() {
  $enviada = $_SERVER['HTTP_X_CHAVE'] ?? '';
  $j = is_file(ARQ_CHAVE) ? json_decode((string)file_get_contents(ARQ_CHAVE), true) : null;
  $hash = is_array($j) ? (string)($j['hash'] ?? '') : '';
  if ($hash === '' || $enviada === '' || !hash_equals($hash, hash('sha256', $enviada))) {
    usleep(400000);
    responde(401, ['ok' => false, 'erro' => 'chave ausente ou inválida (cabeçalho X-Chave)']);
  }
}

/* Nome-base do post: AAAA-MM-DD-tema-sem-acento, minúsculas, números e hífens.
   A data é o dia em que o post deve ser publicado. "-fixo" no fim = só pode sair nessa data. */
function nome_valido($n) {
  if (!is_string($n) || strlen($n) > 80) return false;
  if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})-[a-z0-9]+(?:-[a-z0-9]+)*$/', $n, $m)) return false;
  return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function e_fixo($n) { return substr($n, -5) === '-fixo'; }

function le_json($arq) {
  $j = is_file($arq) ? json_decode((string)file_get_contents($arq), true) : null;
  return is_array($j) ? $j : [];
}

function url_base() {
  return 'https://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
}
