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
function soc_dirs() {
  foreach (['', '/entrada', '/publicar', '/publicar/vertical', '/publicar/normal', '/recusados'] as $d) {
    if (!is_dir(soc_raiz() . $d)) @mkdir(soc_raiz() . $d, 0755, true);
  }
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

/* Vídeos do Muse na TV: copia os APROVADOS para a pasta pública tv/muse-tv (arquivo fixo, que a TV box guarda
   no aparelho e não baixa de novo a cada volta) e grava muse-tv/lista.json, que a TV lê.
   Data do nome: vale até 21 dias depois; "-fixo" só do dia até 3 dias depois. */
function soc_sync_tv() {
  $dir = dirname(__DIR__) . '/muse-tv';
  if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return;
  $hoje = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
  $lista = []; $manter = [];
  foreach (soc_mapa_ler() as $id => $n) {
    if (strpos($id, 'muse:') !== 0 || !soc_nome_valido($n)) continue;
    $orig = soc_raiz() . "/publicar/vertical/$n.mp4";
    if (!is_file($orig)) continue;
    $data = substr($n, 0, 10);
    $fixo = substr($n, -5) === '-fixo';
    $ate = date('Y-m-d', strtotime($data . ($fixo ? ' +3 days' : ' +21 days')));
    if ($ate < $hoje) continue;
    if (!is_file("$dir/$n.mp4") || filesize("$dir/$n.mp4") !== filesize($orig)) {
      if (!@copy($orig, "$dir/$n.parte") || !@rename("$dir/$n.parte", "$dir/$n.mp4")) continue;
      @chmod("$dir/$n.mp4", 0644);
    }
    $item = ['nome' => $n, 'ate' => $ate];
    if ($fixo) $item['de'] = $data;
    $lista[] = $item; $manter[] = "$n.mp4";
  }
  foreach (glob("$dir/*.mp4") ?: [] as $v) if (!in_array(basename($v), $manter, true)) @unlink($v);
  usort($lista, function ($a, $b) { return strcmp($a['nome'], $b['nome']); });
  $json = json_encode($lista, JSON_PRETTY_PRINT);
  if (@file_get_contents("$dir/lista.json") !== $json) { file_put_contents("$dir/lista.json", $json, LOCK_EX); @chmod("$dir/lista.json", 0644); }
}

/* Aprovar. Devolve texto extra para a mensagem da tela, ou '' quando não há versão para as redes. */
function soc_aprovar($id, $conteudo) {
  soc_dirs();
  // vídeo criado pelo Muse: já está na pasta "entrada"
  if (strpos($id, 'muse:') === 0) {
    $nome = substr($id, 5);
    $e = soc_raiz() . '/entrada/' . $nome;
    if (!soc_nome_valido($nome) || !is_file("$e.mp4") || !is_file("$e.txt")) return ' Não achei o vídeo do Muse na pasta de entrada.';
    $p = soc_raiz() . '/publicar/vertical/' . $nome;
    if (file_exists("$p.mp4")) return ' Já existe um vídeo aprovado com esse nome.';
    copy("$e.txt", "$p.txt");
    if (!rename("$e.mp4", "$p.mp4")) { @unlink("$p.txt"); return ' Não consegui mover o vídeo.'; }
    @unlink("$e.txt"); @chmod("$p.mp4", 0644); @chmod("$p.txt", 0644);
    soc_mapa_gravar($id, $nome);
    return ' Vídeo liberado para a TV e para o Muse publicar.';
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
  foreach (glob(soc_raiz() . '/entrada/*.mp4') ?: [] as $v) {
    $n = basename($v, '.mp4');
    if (!soc_nome_valido($n) || !is_file(soc_raiz() . "/entrada/$n.txt")) continue;
    $r[] = ['id' => "muse:$n", 'tipo' => 'video', 'src' => "midia.php?d=entrada&n=$n", 'tag' => 'Vídeo do Muse', 'titulo' => $n,
            'texto' => '', 'origem' => 'Criado pelo Muse · vai para a TV, Instagram e TikTok', 'legenda' => $ler($n, 'entrada'), 'social' => null];
  }
  foreach (soc_mapa_ler() as $id => $n) {
    if (strpos($id, 'muse:') !== 0 || !soc_nome_valido($n) || !is_file(soc_raiz() . "/publicar/vertical/$n.mp4")) continue;
    $r[] = ['id' => $id, 'tipo' => 'video', 'src' => "midia.php?d=publicar&n=$n", 'tag' => 'Vídeo do Muse', 'titulo' => $n,
            'texto' => '', 'origem' => 'Criado pelo Muse', 'legenda' => $ler($n, 'publicar/vertical'), 'social' => null];
  }
  return $r;
}
