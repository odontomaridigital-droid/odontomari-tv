<?php
/* POST /api-social/metricas.php   (JSON)   O Muse envia os números uma vez por dia.
   GET  /api-social/metricas.php            Mostra o último envio recebido (para conferir).
   Cabeçalho obrigatório: X-Chave.

   Corpo do POST:
   { "coletado_em": "2026-12-22T09:00:00-03:00",
     "perfil": { "instagram": {"seguidores": 0, "alcance_7d": 0, "alcance_30d": 0},
                 "tiktok":    {"seguidores": 0, "visualizacoes_7d": 0} },
     "posts": [ { "nome": "2026-12-21-tema", "plataforma": "instagram", "publicado_em": "2026-12-21T18:30:00-03:00",
                  "url": "https://...", "visualizacoes": 0, "curtidas": 0, "comentarios": 0, "compartilhamentos": 0,
                  "salvamentos": null, "alcance": null, "novos_seguidores": null, "tempo_medio_assistido_s": null } ] }
   O que a plataforma não mostra vai como null (nunca como 0). */
require __DIR__ . '/_comum.php';
exige_chave();
$dir = SOCIAL . '/metricas';
if (!is_dir($dir)) @mkdir($dir, 0755, true);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $arqs = glob($dir . '/*.json') ?: [];
  sort($arqs);
  if (!$arqs) responde(200, ['ok' => true, 'ultimo_envio' => null, 'mensagem' => 'nenhuma métrica recebida ainda']);
  $ult = le_json(end($arqs));
  responde(200, ['ok' => true, 'envios_guardados' => count($arqs), 'ultimo_envio' => $ult]);
}
exige_metodo('POST');
$j = corpo_json(400000);

$campos = ['visualizacoes', 'curtidas', 'comentarios', 'compartilhamentos', 'salvamentos', 'alcance', 'novos_seguidores', 'tempo_medio_assistido_s'];
$perfil = [];
foreach (PLATAFORMAS as $pl) {
  $p = $j['perfil'][$pl] ?? null;
  if (!is_array($p)) continue;
  $lim = [];
  foreach ($p as $k => $v) {
    if (preg_match('/^[a-z0-9_]{1,40}$/', (string)$k)) { $n = num_ou_nulo($v); if ($n !== null) $lim[$k] = $n; }
  }
  if ($lim) $perfil[$pl] = $lim;
}
$posts = []; $ignorados = [];
foreach (array_slice(is_array($j['posts'] ?? null) ? $j['posts'] : [], 0, 300) as $p) {
  $nome = is_array($p) ? ($p['nome'] ?? '') : '';
  $pl = is_array($p) ? ($p['plataforma'] ?? '') : '';
  if (!nome_valido($nome) || !in_array($pl, PLATAFORMAS, true)) { $ignorados[] = is_string($nome) ? $nome : '?'; continue; }
  $r = ['nome' => $nome, 'plataforma' => $pl, 'publicado_em' => txt($p['publicado_em'] ?? '', 40), 'url' => txt($p['url'] ?? '', 300)];
  if (!preg_match('#^https://#', $r['url'])) $r['url'] = '';
  foreach ($campos as $c) $r[$c] = num_ou_nulo($p[$c] ?? null);
  $posts[] = $r;
}
if (!$posts && !$perfil) responde(400, ['ok' => false, 'erro' => 'nada aproveitável: envie "perfil" e/ou "posts" (nome AAAA-MM-DD-tema e plataforma instagram, facebook ou tiktok)', 'ignorados' => $ignorados]);

$hoje = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$reg = ['recebido_em' => date('c'), 'coletado_em' => txt($j['coletado_em'] ?? '', 40), 'perfil' => $perfil, 'posts' => $posts];
$arq = $dir . '/' . $hoje . '.json';   // um arquivo por dia: se o Muse mandar de novo no mesmo dia, substitui
if (file_put_contents($arq, json_encode($reg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
  responde(500, ['ok' => false, 'erro' => 'não consegui gravar']);
}
@chmod($arq, 0644);
responde(201, ['ok' => true, 'dia' => $hoje, 'posts_recebidos' => count($posts), 'perfil_recebido' => array_keys($perfil), 'ignorados' => $ignorados]);
