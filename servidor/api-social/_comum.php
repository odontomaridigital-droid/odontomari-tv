<?php
/* API de publicação social da Odontomari (Muse).
   Funções comuns. Este arquivo não abre direto pela internet (.htaccess bloqueia nomes com "_").
   Todos os endereços exigem a chave no cabeçalho X-Chave. */

const SOCIAL = '/home1/odontomari/tv/social';
const ARQ_CHAVE = '/home1/odontomari/social-chave.json';   // fora das pastas do site
const ARQ_CHAVE_AGENTES = '/home1/odontomari/social-chave-agentes.json';   // segunda chave: agentes do computador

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

function chave_confere($arq, $enviada) {
  $j = is_file($arq) ? json_decode((string)file_get_contents($arq), true) : null;
  $hash = is_array($j) ? (string)($j['hash'] ?? '') : '';
  return $hash !== '' && hash_equals($hash, hash('sha256', $enviada));
}

function exige_chave() {
  $enviada = $_SERVER['HTTP_X_CHAVE'] ?? '';
  if ($enviada !== '') {
    if (chave_confere(ARQ_CHAVE, $enviada)) return;
    if (chave_confere(ARQ_CHAVE_AGENTES, $enviada)) {
      // a chave dos agentes só serve para consultar a fila e enviar vídeo
      if (in_array(basename($_SERVER['SCRIPT_FILENAME'] ?? ''), ['status.php', 'temas.php', 'enviar.php'], true)) return;
      responde(403, ['ok' => false, 'erro' => 'a chave dos agentes não vale neste endereço']);
    }
  }
  usleep(400000);
  responde(401, ['ok' => false, 'erro' => 'chave ausente ou inválida (cabeçalho X-Chave)']);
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

/* Lê o corpo da requisição como JSON (Content-Type: application/json). */
function corpo_json($max = 300000) {
  $raw = (string)file_get_contents('php://input', false, null, 0, $max + 1);
  if ($raw === '') responde(400, ['ok' => false, 'erro' => 'corpo vazio: envie um JSON no corpo da requisição (Content-Type: application/json)']);
  if (strlen($raw) > $max) responde(413, ['ok' => false, 'erro' => 'corpo grande demais (limite ' . $max . ' bytes)']);
  $j = json_decode($raw, true);
  if (!is_array($j)) responde(400, ['ok' => false, 'erro' => 'JSON inválido']);
  return $j;
}

/* Número não negativo ou null (campo que a plataforma não mostra deve ir como null, nunca como 0). */
function num_ou_nulo($v) {
  if ($v === null || $v === '' || is_bool($v)) return null;
  if (is_int($v) || is_float($v) || (is_string($v) && is_numeric($v))) {
    $n = $v + 0;
    if ($n < 0 || $n > 1e12) return null;
    return is_float($n) ? round($n, 2) : $n;
  }
  return null;
}

/* Texto limpo: sem quebras repetidas, cortado no limite. */
function txt($v, $max) {
  if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) return '';
  return mb_substr(trim(preg_replace('/\s+/u', ' ', $v)), 0, $max, 'UTF-8');
}

const PLATAFORMAS = ['instagram', 'facebook', 'tiktok'];
const COM_CATEGORIAS = ['agendamento', 'duvida_saude', 'elogio', 'reclamacao', 'outro'];

function com_dirs() {
  foreach (['', '/pendentes', '/aprovados', '/recusados', '/enviados'] as $d) {
    if (!is_dir(SOCIAL . '/comentarios' . $d)) @mkdir(SOCIAL . '/comentarios' . $d, 0755, true);
  }
}
/* Nome do arquivo de um comentário: plataforma-id (só letras, números, ponto, sublinhado e hífen). */
function com_chave($plataforma, $id) {
  $id = preg_replace('/[^A-Za-z0-9_.-]/', '', (string)$id);
  if (!in_array($plataforma, PLATAFORMAS, true) || $id === '' || strlen($id) > 80 || $id[0] === '.') return '';
  return $plataforma . '-' . $id;
}
