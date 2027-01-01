<?php
/* Parte "redes sociais" da página de aprovação.
   Quando a Dra. aprova um conteúdo de saúde que tem versão para as redes, os arquivos (vídeo + legenda)
   vão para social/publicar/vertical e social/publicar/normal. O Muse lê só a pasta "vertical", pela API.
   Nada aqui abre direto pela internet (arquivo começa com "_"). */

function soc_raiz() { return dirname(__DIR__) . '/social'; }
function soc_nome_valido($n) {
  if (!is_string($n) || strlen($n) > 80) return false;
  if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})-[a-z0-9]+(?:-[a-z0-9]+)*$/', $n, $m)) return false;
  return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}
/* Vídeos de TV do Muse: o nome termina em "-tv" (horizontal 1280x720). Aprovados, ficam em tv/videos-muse
   e entram na lista tv/muse-tv.json, que a TV lê junto com as outras. */
function soc_e_tv($n) { return is_string($n) && substr($n, -3) === '-tv'; }
function soc_tv_dir() { return dirname(__DIR__) . '/videos-muse'; }
function soc_tv_json() { return dirname(__DIR__) . '/muse-tv.json'; }
function soc_tv_mexer($fn) {
  $f = soc_tv_json();
  $h = fopen($f, 'c+'); if (!$h) return;
  flock($h, LOCK_EX);
  $j = json_decode(stream_get_contents($h), true);
  if (!is_array($j) || !isset($j['itens']) || !is_array($j['itens'])) $j = ['itens' => []];
  $j['itens'] = array_values($fn($j['itens']));
  $j['atualizado_em'] = date('c');
  ftruncate($h, 0); rewind($h);
  fwrite($h, json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  fflush($h); flock($h, LOCK_UN); fclose($h);
  @chmod($f, 0644);
}
/* A TV não ganha conteúdo novo em fim de semana: se a data do nome cair no sábado ou domingo, começa na segunda. */
function soc_tv_datas($nome) {
  $z = new DateTimeZone('America/Sao_Paulo');
  $hoje = new DateTime('now', $z);
  $de = new DateTime(substr($nome, 0, 10), $z);
  $dow = (int)$de->format('N');
  if ($dow === 6) $de->modify('+2 days'); elseif ($dow === 7) $de->modify('+1 day');
  $ate = clone ($de > $hoje ? $de : $hoje);
  $ate->modify('+14 days');
  return [$de->format('Y-m-d'), $ate->format('Y-m-d')];
}
function soc_dirs() {
  foreach (['', '/entrada', '/publicar', '/publicar/vertical', '/publicar/normal', '/publicar/tv', '/recusados'] as $d) {
    if (!is_dir(soc_raiz() . $d)) @mkdir(soc_raiz() . $d, 0755, true);
  }
  if (!is_dir(soc_tv_dir())) @mkdir(soc_tv_dir(), 0755, true);
}
function soc_mapa_ler() {
  $f = soc_raiz() . '/mapa.json';
  $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
  return is_array($j) ? $j : [];
}
function soc_mapa_gravar($id, $nome) {
  $f = soc_raiz() . '/mapa.json';
  $h = fopen($f, 'c+'); if (!$h) return;
  flock($h, LOCK_EX);
  $j = json_decode(stream_get_contents($h), true); if (!is_array($j)) $j = [];
  if ($nome === null) unset($j[$id]); else $j[$id] = $nome;
  ftruncate($h, 0); rewind($h);
  fwrite($h, json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  fflush($h); flock($h, LOCK_UN); fclose($h);
}
/* só baixa vídeos do repositório da clínica, fixados em um commit */
function soc_url_ok($u) {
  return is_string($u) && preg_match('#^https://cdn\.jsdelivr\.net/gh/odontomaridigital-droid/odontomari-tv@[0-9a-f]{7,40}/[A-Za-z0-9._/-]+\.mp4$#', $u);
}
function soc_baixar_mp4($url, $destino) {
  if (!soc_url_ok($url)) return false;
  $tmp = $destino . '.parte';
  $ok = false;
  if (function_exists('curl_init')) {
    $f = fopen($tmp, 'wb');
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_FILE => $f, CURLOPT_TIMEOUT => 90, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
                           CURLOPT_USERAGENT => 'odontomari-tv', CURLOPT_FAILONERROR => true]);
    $ok = curl_exec($c) !== false; curl_close($c); fclose($f);
  } else {
    $ctx = stream_context_create(['http' => ['timeout' => 90, 'header' => "User-Agent: odontomari-tv\r\n"]]);
    $ok = @copy($url, $tmp, $ctx);
  }
  if (!$ok || !is_file($tmp) || filesize($tmp) < 10000 || filesize($tmp) > 80 * 1024 * 1024) { @unlink($tmp); return false; }
  $h = fopen($tmp, 'rb'); $cab = fread($h, 12); fclose($h);
  if (strlen($cab) < 12 || substr($cab, 4, 4) !== 'ftyp') { @unlink($tmp); return false; }
  if (!rename($tmp, $destino)) { @unlink($tmp); return false; }
  @chmod($destino, 0644);
  return true;
}
function soc_item($conteudo, $id) {
  foreach ($conteudo['aguardando_aprovacao'] ?? [] as $it) if (($it['id'] ?? '') === $id) return $it;
  return null;
}
function soc_remove_pub($nome) {
  foreach (['vertical', 'normal'] as $d) foreach (['mp4', 'txt'] as $x) @unlink(soc_raiz() . "/publicar/$d/$nome.$x");
}

/* Aprovar. Devolve texto extra para a mensagem da tela, ou '' quando não há versão para as redes. */
function soc_aprovar($id, $conteudo) {
  soc_dirs();
  // vídeo criado pelo Muse: já está na pasta "entrada"
  if (strpos($id, 'muse:') === 0) {
    $nome = substr($id, 5);
    $e = soc_raiz() . '/entrada/' . $nome;
    if (!soc_nome_valido($nome) || !is_file("$e.mp4") || !is_file("$e.txt")) return ' Não achei o vídeo do Muse na pasta de entrada.';
    if (soc_e_tv($nome)) {
      $dst = soc_tv_dir() . "/$nome.mp4";
      if (file_exists($dst)) return ' Já existe um vídeo de TV aprovado com esse nome.';
      @copy("$e.txt", soc_raiz() . "/publicar/tv/$nome.txt");
      if (!rename("$e.mp4", $dst)) return ' Não consegui mover o vídeo para a TV.';
      @unlink("$e.txt"); @chmod($dst, 0644);
      list($de, $ate) = soc_tv_datas($nome);
      soc_tv_mexer(function ($l) use ($id, $nome, $de, $ate) {
        $l = array_filter($l, function ($x) use ($id) { return ($x['id'] ?? '') !== $id; });
        $l[] = ['id' => $id, 'nome' => $nome, 'src' => "videos-muse/$nome.mp4", 'de' => $de, 'ate' => $ate];
        return $l;
      });
      soc_mapa_gravar($id, $nome);
      return " Vídeo liberado para a TV: aparece em até 5 minutos, a partir de $de.";
    }
    $p = soc_raiz() . '/publicar/vertical/' . $nome;
    if (file_exists("$p.mp4")) return ' Já existe um vídeo aprovado com esse nome.';
    copy("$e.txt", "$p.txt");
    if (!rename("$e.mp4", "$p.mp4")) { @unlink("$p.txt"); return ' Não consegui mover o vídeo.'; }
    @unlink("$e.txt"); @chmod("$p.mp4", 0644); @chmod("$p.txt", 0644);
    soc_mapa_gravar($id, $nome);
    return ' Vídeo liberado para o Muse publicar.';
  }
  $it = soc_item($conteudo, $id);
  $s = is_array($it['social'] ?? null) ? $it['social'] : null;
  if (!$s) return '';
  $nome = (string)($s['nome'] ?? '');
  $leg = trim((string)($it['legenda'] ?? ''));
  if (!soc_nome_valido($nome) || $leg === '') return ' Sem versão válida para as redes (falta nome ou legenda).';
  $falhou = false;
  foreach (['vertical', 'normal'] as $d) {
    $alvo = soc_raiz() . "/publicar/$d/$nome";
    if (empty($s[$d])) { if ($d === 'vertical') $falhou = true; continue; }
    file_put_contents("$alvo.txt", $leg . "\n", LOCK_EX);
    if (!soc_baixar_mp4($s[$d], "$alvo.mp4")) { @unlink("$alvo.txt"); $falhou = true; }
  }
  if ($falhou) { soc_remove_pub($nome); return ' Atenção: não consegui copiar o vídeo para as redes. Tente de novo.'; }
  soc_mapa_gravar($id, $nome);
  return ' Vídeo e legenda liberados para o Muse.';
}

function soc_desfazer($id) {
  $mapa = soc_mapa_ler();
  $nome = $mapa[$id] ?? '';
  if (!soc_nome_valido($nome)) return;
  if (strpos($id, 'muse:') === 0 && soc_e_tv($nome)) {
    $v = soc_tv_dir() . "/$nome.mp4"; $t = soc_raiz() . "/publicar/tv/$nome.txt"; $e = soc_raiz() . "/entrada/$nome";
    if (is_file($v) && !file_exists("$e.mp4")) { rename($v, "$e.mp4"); if (is_file($t)) { copy($t, "$e.txt"); @unlink($t); } }
    soc_tv_mexer(function ($l) use ($id) { return array_filter($l, function ($x) use ($id) { return ($x['id'] ?? '') !== $id; }); });
    soc_mapa_gravar($id, null);
    return;
  }
  if (strpos($id, 'muse:') === 0) {
    $p = soc_raiz() . "/publicar/vertical/$nome"; $e = soc_raiz() . "/entrada/$nome";
    if (is_file("$p.mp4") && is_file("$p.txt") && !file_exists("$e.mp4")) { copy("$p.txt", "$e.txt"); rename("$p.mp4", "$e.mp4"); @unlink("$p.txt"); }
    soc_mapa_gravar($id, null);
    return;
  }
  soc_remove_pub($nome);
  soc_mapa_gravar($id, null);
}

/* Recusar: guarda o motivo e acrescenta ao temas.txt, para o robô e o Muse não repetirem o erro. */
function soc_recusar($id, $motivo, $conteudo) {
  soc_dirs();
  $motivo = trim(preg_replace('/\s+/u', ' ', (string)$motivo));
  $motivo = mb_substr($motivo, 0, 300, 'UTF-8');
  $nome = ''; $origem = 'Robô'; $titulo = '';
  if (strpos($id, 'muse:') === 0) {
    $nome = substr($id, 5); $origem = 'Muse';
    $e = soc_raiz() . '/entrada/' . $nome;
    if (soc_nome_valido($nome)) { @unlink("$e.mp4"); @unlink("$e.txt"); }
  } else {
    $it = soc_item($conteudo, $id);
    $titulo = (string)($it['titulo'] ?? '');
    $nome = (string)($it['social']['nome'] ?? '');
  }
  if (!soc_nome_valido($nome)) return;
  $dados = ['nome' => $nome, 'origem' => $origem, 'titulo' => $titulo, 'motivo' => $motivo, 'quando' => date('c')];
  file_put_contents(soc_raiz() . "/recusados/$nome.json", json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
  $tema = preg_replace('/^\d{4}-\d{2}-\d{2}-/', '', $nome);
  $linha = substr($nome, 0, 10) . ' ' . str_replace('-', ' ', $tema) . ' "recusado"' . ($motivo !== '' ? ': ' . $motivo : '');
  file_put_contents(soc_raiz() . '/temas.txt', $linha . "\n", FILE_APPEND | LOCK_EX);
}

/* Itens do Muse para a lista da tela: os que esperam (entrada) e os já liberados (para poder desfazer). */
function soc_itens_muse() {
  $r = [];
  $ler = function ($nome, $dir) {
    $t = soc_raiz() . "/$dir/$nome.txt";
    return is_file($t) ? trim((string)file_get_contents($t)) : '';
  };
  $monta = function ($id, $n, $src, $leg) {
    $tv = soc_e_tv($n);
    return ['id' => $id, 'tipo' => 'video', 'src' => $src, 'tag' => $tv ? 'Vídeo do Muse para a TV' : 'Vídeo do Muse', 'titulo' => $n,
            'texto' => '', 'origem' => $tv ? 'Criado pelo Muse · vai só para a TV da sala de espera' : 'Criado pelo Muse',
            'legenda' => $leg, 'social' => null, 'tv' => $tv];
  };
  foreach (glob(soc_raiz() . '/entrada/*.mp4') ?: [] as $v) {
    $n = basename($v, '.mp4');
    if (!soc_nome_valido($n) || !is_file(soc_raiz() . "/entrada/$n.txt")) continue;
    $r[] = $monta("muse:$n", $n, "midia.php?d=entrada&n=$n", $ler($n, 'entrada'));
  }
  foreach (soc_mapa_ler() as $id => $n) {
    if (strpos($id, 'muse:') !== 0 || !soc_nome_valido($n)) continue;
    if (soc_e_tv($n)) {
      if (!is_file(soc_tv_dir() . "/$n.mp4")) continue;
      $r[] = $monta($id, $n, "../videos-muse/$n.mp4", $ler($n, 'publicar/tv'));
    } else {
      if (!is_file(soc_raiz() . "/publicar/vertical/$n.mp4")) continue;
      $r[] = $monta($id, $n, "midia.php?d=publicar&n=$n", $ler($n, 'publicar/vertical'));
    }
  }
  return $r;
}


/* Barra de navegação das páginas de aprovação (vídeos, comentários, resultados). */
function soc_nav_css() {
  return '.nav{display:flex;flex-wrap:wrap;gap:6px;background:#8f0e15;padding:8px 10px;position:sticky;top:0;z-index:9}.nav a{flex:1 1 auto;text-align:center;color:#fff;text-decoration:none;padding:9px 4px;border-radius:8px;font-size:14px;font-weight:600;background:rgba(255,255,255,.12)}.nav a.on{background:#fff;color:#b8121b}.nav b{background:#ffd34d;color:#5a3d00;border-radius:10px;padding:0 6px;margin-left:4px;font-size:12px}';
}
function soc_nav($ativa) {
  $n = count(glob(soc_raiz() . '/comentarios/pendentes/*.json') ?: []);
  $a = function ($k, $href, $txt) use ($ativa) { return '<a href="' . $href . '"' . ($ativa === $k ? ' class="on"' : '') . '>' . $txt . '</a>'; };
  return '<nav class="nav">' . $a('videos', './', 'Vídeos') . $a('comentarios', 'comentarios.php', 'Comentários' . ($n ? '<b>' . $n . '</b>' : '')) . $a('resultados', 'resultados.php', 'Resultados') . $a('sugestoes', 'sugestoes.php', 'Sugestões') . $a('historico', 'historico.php', 'Histórico') . '</nav>';
}
function soc_plat($p) { return $p === 'tiktok' ? 'TikTok' : ($p === 'instagram' ? 'Instagram' : ($p === 'facebook' ? 'Facebook' : (string)$p)); }

/* Registro completo das decisões: o que foi decidido, quando e com qual usuário.
   Fica em social/ (fechada para a internet), porque o aprovacoes.json é público: o usuário nunca vai para lá.
   O aprovacoes.json guarda só as 200 últimas; este guarda todas. */
function soc_reg_arq() { return soc_raiz() . '/registro-decisoes.json'; }
function soc_reg_ler($publico) {
  $j = is_file(soc_reg_arq()) ? json_decode((string)file_get_contents(soc_reg_arq()), true) : null;
  return soc_reg_juntar(is_array($j) ? $j : [], $publico);
}
/* Junta o registro com o histórico público (decisões de antes do registro), sem repetir. Mais recente primeiro. */
function soc_reg_juntar($reg, $publico) {
  $tem = [];
  foreach ($reg as $h) $tem[($h['id'] ?? '') . '|' . ($h['quando'] ?? '') . '|' . ($h['acao'] ?? '')] = true;
  foreach ($publico as $h) {
    $k = ($h['id'] ?? '') . '|' . ($h['quando'] ?? '') . '|' . ($h['acao'] ?? '');
    if (!empty($h['id']) && !isset($tem[$k])) { $reg[] = $h; $tem[$k] = true; }
  }
  usort($reg, function ($a, $b) { return strtotime($b['quando'] ?? '') <=> strtotime($a['quando'] ?? ''); });
  return $reg;
}
function soc_reg_gravar($novo, $publico) {
  soc_dirs();
  $f = fopen(soc_reg_arq(), 'c+'); if (!$f) return;
  flock($f, LOCK_EX);
  $j = json_decode(stream_get_contents($f), true);
  $j = soc_reg_juntar(array_merge([$novo], is_array($j) ? $j : []), $publico);
  $t = json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if ($t !== false) { ftruncate($f, 0); rewind($f); fwrite($f, $t); }
  fflush($f); flock($f, LOCK_UN); fclose($f);
}
function soc_data_hora($q) {
  if (empty($q)) return '';
  try { $d = new DateTime($q); } catch (Exception $x) { return ''; }
  $d->setTimezone(new DateTimeZone('America/Sao_Paulo'));
  return $d->format('d/m/Y') . ' às ' . $d->format('H:i');
}
/* Vídeos da pasta tv/videos (colocados direto pelo cPanel): também precisam de aprovação para a TV mostrar. */
function soc_videos_pasta() {
  $r = [];
  foreach (glob(dirname(__DIR__) . '/videos/*') ?: [] as $f) {
    if (!is_file($f) || !in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), ['mp4', 'webm'], true)) continue;
    $id = 'videos/' . rawurlencode(basename($f));
    $t = ucfirst(str_replace(['-', '_'], ' ', preg_replace('/^\d+[-_ ]*/', '', pathinfo($f, PATHINFO_FILENAME))));
    $r[] = ['id' => $id, 'tipo' => 'video', 'src' => '../' . $id, 'tag' => 'Vai para: TV', 'titulo' => '(TV) ' . $t, 'texto' => '',
            'origem' => 'Vídeo antigo da TV, colocado na pasta "videos"', 'legenda' => '', 'social' => null];
  }
  return $r;
}
