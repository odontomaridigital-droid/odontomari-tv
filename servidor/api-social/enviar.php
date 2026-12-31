<?php
/* POST /api-social/enviar.php   (multipart/form-data)
   Nome terminando em -tv = vídeo horizontal 1280x720 para a TV da sala de espera (não vai para as redes).
   Envia um vídeo do Muse para a pasta "entrada", onde espera a aprovação da Dra. Marinalva.
   Campos:  nome    = AAAA-MM-DD-tema-sem-acento  (data = dia da publicação; "-fixo" no fim se a data for fixa)
            video   = arquivo .mp4 vertical 1080x1920
            legenda = arquivo .txt  OU  campo de texto "legenda"   (até 2200 caracteres)
   Cabeçalho obrigatório: X-Chave. */
require __DIR__ . '/_comum.php';
exige_metodo('POST');
exige_chave();

$MAX_VIDEO = 80 * 1024 * 1024;
$nome = $_POST['nome'] ?? '';
if (!nome_valido($nome)) {
  responde(400, ['ok' => false, 'erro' => 'nome inválido. Use AAAA-MM-DD-tema-sem-acento (minúsculas, números e hífens, até 80 letras); acrescente -fixo no fim se o post só puder sair nessa data.']);
}

// legenda
$leg = '';
if (isset($_FILES['legenda']) && $_FILES['legenda']['error'] === UPLOAD_ERR_OK) {
  $leg = (string)file_get_contents($_FILES['legenda']['tmp_name']);
} elseif (isset($_POST['legenda'])) {
  $leg = (string)$_POST['legenda'];
}
$leg = trim(str_replace("\r\n", "\n", $leg));
if ($leg === '') responde(400, ['ok' => false, 'erro' => 'legenda ausente']);
if (!mb_check_encoding($leg, 'UTF-8')) responde(400, ['ok' => false, 'erro' => 'a legenda precisa estar em UTF-8']);
if (mb_strlen($leg, 'UTF-8') > 2200) responde(400, ['ok' => false, 'erro' => 'legenda acima de 2200 caracteres']);

// vídeo
if (!isset($_FILES['video'])) responde(400, ['ok' => false, 'erro' => 'vídeo ausente (campo "video")']);
$v = $_FILES['video'];
if ($v['error'] === UPLOAD_ERR_INI_SIZE || $v['error'] === UPLOAD_ERR_FORM_SIZE) {
  responde(413, ['ok' => false, 'erro' => 'vídeo maior que o limite do servidor']);
}
if ($v['error'] !== UPLOAD_ERR_OK) responde(400, ['ok' => false, 'erro' => 'falha no envio do vídeo (código ' . $v['error'] . ')']);
if ($v['size'] > $MAX_VIDEO) responde(413, ['ok' => false, 'erro' => 'vídeo maior que 80 MB']);
$f = fopen($v['tmp_name'], 'rb');
$cab = $f ? fread($f, 12) : '';
if ($f) fclose($f);
if (strlen($cab) < 12 || substr($cab, 4, 4) !== 'ftyp') responde(400, ['ok' => false, 'erro' => 'o arquivo não parece um .mp4']);

// não sobrescreve nada
foreach ([SOCIAL . '/entrada/' . $nome . '.mp4', SOCIAL . '/publicar/vertical/' . $nome . '.mp4',
          SOCIAL . '/recusados/' . $nome . '.json'] as $existe) {
  if (file_exists($existe)) {
    responde(409, ['ok' => false, 'erro' => 'já existe um post com esse nome (em entrada, aprovado ou recusado). Use outro nome, por exemplo com outra data.']);
  }
}

$destino = SOCIAL . '/entrada/' . $nome;
if (file_put_contents($destino . '.txt', $leg . "\n", LOCK_EX) === false) {
  responde(500, ['ok' => false, 'erro' => 'não consegui gravar a legenda']);
}
// o vídeo é o último a entrar: a página de aprovação só enxerga o par completo
if (!move_uploaded_file($v['tmp_name'], $destino . '.parte') || !rename($destino . '.parte', $destino . '.mp4')) {
  @unlink($destino . '.txt');
  responde(500, ['ok' => false, 'erro' => 'não consegui gravar o vídeo']);
}
@chmod($destino . '.mp4', 0644);
@chmod($destino . '.txt', 0644);

responde(201, ['ok' => true, 'nome' => $nome, 'status' => 'aguardando aprovação da Dra. Marinalva',
               'tamanho' => filesize($destino . '.mp4'), 'sha256' => hash_file('sha256', $destino . '.mp4')]);
