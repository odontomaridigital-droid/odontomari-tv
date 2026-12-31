<?php
/* Aprovação única: "muse:NOME" (redes) e "muse:NOME-tv" (TV) são o mesmo vídeo em dois formatos.
   A Dra. vê um item só e a decisão vale para os dois (pedido do Fernando em 31/12/2026). */
function par_gemeo($id) {
  if (strpos($id, 'muse:') !== 0) return '';
  return substr($id, -3) === '-tv' ? substr($id, 0, -3) : $id . '-tv';
}

/* Quem mais recebe esta decisão: [outro id] ou []. Nunca mexe num par que já teve decisão própria. */
function par_outro($id, $acao, $ap) {
  $g = par_gemeo($id);
  $n = substr($g, 5);
  if ($g === '' || !soc_nome_valido($n)) return [];
  if ($acao === 'desfazer') {
    $mapa = soc_mapa_ler();
    return isset($mapa[$g], $mapa[$id]) && in_array($g, $ap['aprovados'], true) && in_array($id, $ap['aprovados'], true) ? [$g] : [];
  }
  if (in_array($g, $ap['aprovados'], true) || in_array($g, $ap['recusados'], true)) return [];
  $e = soc_raiz() . '/entrada/' . $n;
  return is_file("$e.mp4") && is_file("$e.txt") ? [$g] : [];
}

/* Junta os pares numa lista da tela. Fica o item das redes, com o link para a versão da TV. */
function par_juntar($itens, $so = null) {
  $por = [];
  foreach ($itens as $i) if ($so === null || in_array($i['id'], $so, true)) $por[$i['id']] = $i;
  $saida = [];
  foreach ($itens as $i) {
    $g = par_gemeo($i['id']);
    if ($g !== '' && isset($por[$i['id']], $por[$g])) {
      if (substr($i['id'], -3) === '-tv') continue;
      $i['tag'] = 'Vídeo do Muse · redes + TV';
      $i['titulo'] .= ' (redes + TV)';
      $i['origem'] = 'Criado pelo Muse · uma decisão vale para as redes e para a TV';
      $i['src_tv'] = $por[$g]['src'];
    }
    $saida[] = $i;
  }
  return $saida;
}
