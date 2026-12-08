// Painel de contagem do QR v5 (só administrador logado). SEM JavaScript. Filtros por data, origem e sistema (só na visualização).
// Acesse: queroqueropag.com.br/home/?ver_contagem_qr=1
add_action('template_redirect', function () {
  if (!isset($_GET['ver_contagem_qr']) || !current_user_can('manage_options')) return;

  $dados = get_option('contagem_abrir_app', []);
  if (!is_array($dados)) $dados = [];
  ksort($dados);

  $tema   = (isset($_GET['tema']) && $_GET['tema'] === 'claro') ? 'claro' : 'escuro';
  $escuro = ($tema === 'escuro');

  // ---- catálogo de origens e sistemas ----
  $nomes = [
    'site' => 'Site (QR)', 'site-selo' => 'Site (selos das lojas)', 'app' => 'App (captura simplificada)',
    'avaliacao' => 'Avaliação nas lojas', 'loja' => 'Loja física', 'impresso' => 'Material impresso',
    'campanha' => 'Campanha', 'outras' => 'Outras origens', 'sem_origem' => 'Tabloide',
  ];
  $nomes_filtro = [
    'site' => 'Site (QR)', 'site-selo' => 'Site (selos das lojas)', 'app' => 'App', 'avaliacao' => 'Avaliação',
    'loja' => 'Loja física', 'impresso' => 'Material impresso', 'campanha' => 'Campanha', 'outras' => 'Outras origens',
    'sem_origem' => 'Tabloide (sem origem)',
  ];
  $sistemas = ['ios' => 'iOS', 'android' => 'Android', 'outro' => 'Outro (desktop)'];
  $e_site   = ['site', 'site-selo'];

  // ---- filtros (só visualização) ----
  $fo = isset($_GET['origem']) ? sanitize_key($_GET['origem']) : '';
  if (!isset($nomes_filtro[$fo])) $fo = '';
  $fs = isset($_GET['sistema']) ? sanitize_key($_GET['sistema']) : '';
  if (!isset($sistemas[$fs])) $fs = '';

  // ---- período ----
  $hoje    = wp_date('Y-m-d');
  $re_data = '/^\d{4}-\d{2}-\d{2}$/';
  $chaves  = array_keys($dados);
  $prim    = $chaves ? $chaves[0] : null;

  if (isset($_GET['de']) && preg_match($re_data, $_GET['de'])) {
    $de  = $_GET['de'];
    $ate = (isset($_GET['ate']) && preg_match($re_data, $_GET['ate'])) ? $_GET['ate'] : $hoje;
  } else {
    $p = isset($_GET['periodo']) ? sanitize_key($_GET['periodo']) : '30';
    if ($p === 'tudo') {
      $de = $prim ? $prim : $hoje;
    } else {
      $n_ = ($p === '7') ? 7 : (($p === '90') ? 90 : 30);
      $de = wp_date('Y-m-d', time() - ($n_ - 1) * DAY_IN_SECONDS);
    }
    $ate = $hoje;
  }
  if ($de > $ate) { $tmp = $de; $de = $ate; $ate = $tmp; }

  $t_ini = strtotime($de . ' 12:00:00');
  $t_fim = strtotime($ate . ' 12:00:00');
  $nd    = (int) round(($t_fim - $t_ini) / DAY_IN_SECONDS) + 1;
  if ($nd < 1) $nd = 1;
  if ($nd > 400) $nd = 400;

  // intervalos dos atalhos (7, 30, 90 dias e tudo) e qual está ativo
  $atalhos = [
    '7'    => ['7 dias',  wp_date('Y-m-d', time() - 6 * DAY_IN_SECONDS)],
    '30'   => ['30 dias', wp_date('Y-m-d', time() - 29 * DAY_IN_SECONDS)],
    '90'   => ['90 dias', wp_date('Y-m-d', time() - 89 * DAY_IN_SECONDS)],
    'tudo' => ['Tudo',    $prim ? $prim : $hoje],
  ];

  if ($escuro) {
    $cores = ['site' => '#4CB574', 'site-selo' => '#8FD3A5', 'loja' => '#F1CB0D', 'impresso' => '#E08A1E',
              'campanha' => '#5FA3E0', 'outras' => '#9AA3AD', 'sem_origem' => '#566872', 'app' => '#A78BFA', 'avaliacao' => '#F472B6'];
    $c_site = '#4CB574'; $c_outros = '#566872'; $c_total = '#F1CB0D';
    $c_os = ['ios' => '#E6EFE9', 'android' => '#4CB574', 'outro' => '#F1CB0D'];
  } else {
    $cores = ['site' => '#24723B', 'site-selo' => '#6BAF7E', 'loja' => '#F1CB0D', 'impresso' => '#E08A1E',
              'campanha' => '#3B82C4', 'outras' => '#8A8F98', 'sem_origem' => '#C9CED6', 'app' => '#7C5CD6', 'avaliacao' => '#D6489C'];
    $c_site = '#24723B'; $c_outros = '#C9CED6'; $c_total = '#d4a900';
    $c_os = ['ios' => '#142B1C', 'android' => '#24723B', 'outro' => '#F1CB0D'];
  }

  // ---- agrega um intervalo aplicando os filtros (origem e sistema) só na visualização ----
  // Os dados guardam origem e sistema separados (sem cruzar). Com os dois filtros, a parte cruzada é
  // estimada pela proporção do próprio dia: total = acessos x P(origem) x P(sistema).
  $agrega = function ($ini, $qtd) use ($dados, $fo, $fs, $e_site) {
    $out = ['dias' => [], 'orig' => [], 'os' => ['ios' => 0.0, 'android' => 0.0, 'outro' => 0.0]];
    for ($j = 0; $j < $qtd; $j++) {
      $dia = wp_date('Y-m-d', $ini + $j * DAY_IN_SECONDS);
      $d   = isset($dados[$dia]) && is_array($dados[$dia]) ? $dados[$dia] : [];

      $mo = [
        'ios'     => (int) (isset($d['ios']) ? $d['ios'] : 0),
        'android' => (int) (isset($d['android']) ? $d['android'] : 0),
        'outro'   => (int) (isset($d['outro']) ? $d['outro'] : 0),
      ];
      $tot  = array_sum($mo);
      $orig = isset($d['origem']) && is_array($d['origem']) ? array_map('intval', $d['origem']) : [];
      $soma = array_sum($orig);
      if ($tot > $soma) $orig['sem_origem'] = (isset($orig['sem_origem']) ? $orig['sem_origem'] : 0) + ($tot - $soma);

      $r = ['total' => 0.0, 'site' => 0.0, 'ios' => 0.0, 'android' => 0.0, 'outro' => 0.0];
      if ($tot > 0) {
        $pO = ($fo === '') ? 1.0 : 0.0;
        $pSite = 0.0;
        foreach ($orig as $o => $q) {
          if ($fo === '' || $o === $fo) {
            if ($fo !== '') $pO += $q / $tot;
            if (in_array($o, $e_site, true)) $pSite += $q / $tot;
          }
        }
        $pS = ($fs === '') ? 1.0 : 0.0;
        if ($fs !== '') $pS = $mo[$fs] / $tot;

        $r['total'] = $tot * $pO * $pS;
        $r['site']  = $tot * $pSite * $pS;
        foreach ($mo as $s => $q) {
          if ($fs === '' || $s === $fs) $r[$s] = $q * $pO;
        }
        foreach ($orig as $o => $q) {
          if ($fo === '' || $o === $fo) $out['orig'][$o] = (isset($out['orig'][$o]) ? $out['orig'][$o] : 0.0) + $q * $pS;
        }
      }
      $r['outros'] = $r['total'] - $r['site'];
      $out['dias'][$dia] = $r;
      foreach (['ios', 'android', 'outro'] as $s) $out['os'][$s] += $r[$s];
    }
    return $out;
  };

  $cur  = $agrega($t_ini, $nd);
  $dias = $cur['dias'];

  $geral_f = array_sum(array_column($dias, 'total'));
  $site_f  = array_sum(array_column($dias, 'site'));
  $outr_f  = $geral_f - $site_f;
  $geral   = (int) round($geral_f);
  $site_t  = (int) round($site_f);
  $outr_t  = (int) round($outr_f);
  $pct     = $geral_f > 0 ? round($site_f / $geral_f * 100, 1) : 0;
  $media   = $nd ? round($geral_f / $nd, 1) : 0;

  $melhor = ['dia' => '-', 'n' => 0];
  foreach ($dias as $dk => $x) {
    if ($x['total'] > $melhor['n']) $melhor = ['dia' => substr($dk, 8, 2) . '/' . substr($dk, 5, 2), 'n' => $x['total']];
  }
  $melhor['n'] = (int) round($melhor['n']);

  // ---- período anterior (mesmo número de dias, logo antes) ----
  $tem_prev = ($prim !== null && wp_date('Y-m-d', $t_ini - DAY_IN_SECONDS) >= $prim);
  $prev_total = 0; $prev_site = 0;
  if ($tem_prev) {
    $pv = $agrega($t_ini - $nd * DAY_IN_SECONDS, $nd);
    $prev_total = array_sum(array_column($pv['dias'], 'total'));
    $prev_site  = array_sum(array_column($pv['dias'], 'site'));
  }
  $prev_outros = $prev_total - $prev_site;
  $rot_prev = $tem_prev ? wp_date('d/m', $t_ini - $nd * DAY_IN_SECONDS) . ' &ndash; ' . wp_date('d/m', $t_ini - DAY_IN_SECONDS) : '';

  $delta = function ($cur_, $prev_) use ($tem_prev) {
    if (!$tem_prev) return '<span class="dl nd">-</span>';
    if (round($prev_) == 0) return '<span class="dl nd">' . (round($cur_) ? 'novo' : '-') . '</span>';
    $p = ($cur_ - $prev_) / $prev_ * 100;
    return '<span class="dl ' . ($p >= 0 ? 'up' : 'dn') . '">' . ($p >= 0 ? '&#8593;' : '&#8595;') . ' '
      . number_format(abs($p), 1, ',', '.') . '%</span>';
  };
  $linha = function ($ic, $lb, $sub, $val, $dl) {
    return '<div class="row"><div class="ic">' . $ic . '</div><div class="lb"><b>' . $lb . '</b><small>' . $sub . '</small></div>'
      . '<div class="vl"><strong><span class="num" style="--n:' . (int) $val . '"></span></strong>' . $dl . '</div></div>';
  };

  // ---- gráfico de linhas (SVG) ----
  $W = 760; $H = 290; $ml = 34; $mr = 12; $mt = 14; $mb = 30;
  $pw = $W - $ml - $mr;
  $ph = $H - $mt - $mb;
  $mx = 1;
  foreach ($dias as $x) if ($x['total'] > $mx) $mx = $x['total'];
  $stepy = max(1, (int) ceil($mx / 4));
  $ymax  = $stepy * 4;
  $X = function ($i) use ($ml, $pw, $nd) { return $nd > 1 ? $ml + $pw * $i / ($nd - 1) : $ml + $pw / 2; };
  $Y = function ($v) use ($mt, $ph, $ymax) { return $mt + $ph - ($v / $ymax * $ph); };
  $suave = function ($vals) use ($X, $Y) {
    $pts = [];
    foreach (array_values($vals) as $i => $v) $pts[] = [$X($i), $Y($v)];
    $d = 'M' . round($pts[0][0], 1) . ',' . round($pts[0][1], 1);
    for ($i = 1; $i < count($pts); $i++) {
      $cx = ($pts[$i - 1][0] + $pts[$i][0]) / 2;
      $d .= ' C' . round($cx, 1) . ',' . round($pts[$i - 1][1], 1) . ' ' . round($cx, 1) . ',' . round($pts[$i][1], 1)
        . ' ' . round($pts[$i][0], 1) . ',' . round($pts[$i][1], 1);
    }
    return [$d, $pts];
  };

  $svg = '';
  if ($nd > 0) {
    $tot_v  = array_values(array_column($dias, 'total'));
    $site_v = array_values(array_column($dias, 'site'));
    $rots   = [];
    foreach (array_keys($dias) as $dk) $rots[] = substr($dk, 8, 2) . '/' . substr($dk, 5, 2);
    list($dt, $pt) = $suave($tot_v);
    list($ds, $ps) = $suave($site_v);
    $base   = $Y(0);
    $area_t = $dt . ' L' . round($pt[$nd - 1][0], 1) . ',' . round($base, 1) . ' L' . round($pt[0][0], 1) . ',' . round($base, 1) . ' Z';
    $area_s = $ds . ' L' . round($ps[$nd - 1][0], 1) . ',' . round($base, 1) . ' L' . round($ps[0][0], 1) . ',' . round($base, 1) . ' Z';

    $svg  = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Escaneamentos por dia">';
    $svg .= '<defs><linearGradient id="gt" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c_total . '" stop-opacity=".35"/><stop offset="1" stop-color="' . $c_total . '" stop-opacity="0"/></linearGradient>'
      . '<linearGradient id="gs" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c_site . '" stop-opacity=".4"/><stop offset="1" stop-color="' . $c_site . '" stop-opacity="0"/></linearGradient></defs>';
    for ($k = 0; $k <= 4; $k++) {
      $y = $Y($stepy * $k);
      $svg .= '<line class="gl" x1="' . $ml . '" x2="' . ($W - $mr) . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '"/>'
        . '<text class="ax" x="' . ($ml - 8) . '" y="' . round($y + 4, 1) . '" text-anchor="end">' . ($stepy * $k) . '</text>';
    }
    $lab = max(1, (int) ceil($nd / 8));
    foreach ($rots as $i => $r) {
      if ($i % $lab === 0) $svg .= '<text class="ax" x="' . round($X($i), 1) . '" y="' . ($H - 8) . '" text-anchor="middle">' . esc_html($r) . '</text>';
    }
    $svg .= '<path class="ar" d="' . $area_t . '" fill="url(#gt)"/><path class="ar" d="' . $area_s . '" fill="url(#gs)"/>'
      . '<path class="ln" pathLength="1" d="' . $dt . '" stroke="' . $c_total . '"/>'
      . '<path class="ln" pathLength="1" d="' . $ds . '" stroke="' . $c_site . '" style="animation-delay:.6s"/>';

    $cw = $nd > 1 ? $pw / ($nd - 1) : $pw;
    foreach ($rots as $i => $r) {
      $x  = $X($i);
      $tw = 112; $th = 58;
      $tx = min(max($x - $tw / 2, 2), $W - $tw - 2);
      $svg .= '<g class="hv"><rect class="hit" x="' . round($x - $cw / 2, 1) . '" y="' . $mt . '" width="' . round($cw, 1) . '" height="' . $ph . '"/>'
        . '<line class="dt gl" x1="' . round($x, 1) . '" x2="' . round($x, 1) . '" y1="' . $mt . '" y2="' . round($base, 1) . '" style="stroke-dasharray:none"/>'
        . '<circle class="dt" cx="' . round($x, 1) . '" cy="' . round($Y($tot_v[$i]), 1) . '" r="4.5" fill="' . $c_total . '"/>'
        . '<circle class="dt" cx="' . round($x, 1) . '" cy="' . round($Y($site_v[$i]), 1) . '" r="4.5" fill="' . $c_site . '"/>'
        . '<g class="tip"><rect class="tipbg" x="' . round($tx, 1) . '" y="' . $mt . '" width="' . $tw . '" height="' . $th . '" rx="9"/>'
        . '<text class="tipt b" x="' . round($tx + 10, 1) . '" y="' . ($mt + 18) . '">' . esc_html($r) . '</text>'
        . '<text class="tipt" x="' . round($tx + 10, 1) . '" y="' . ($mt + 34) . '">Total: ' . (int) round($tot_v[$i]) . '</text>'
        . '<text class="tipt" x="' . round($tx + 10, 1) . '" y="' . ($mt + 50) . '">Site: ' . (int) round($site_v[$i]) . '</text></g></g>';
    }
    $svg .= '</svg>';
  }

  // ---- cartão "Comparar" ----
  $cmp  = $linha('<svg viewBox="0 0 24 24" fill="none" stroke="#F1CB0D" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 5C7 3.89543 7.89543 3 9 3H15C16.1046 3 17 3.89543 17 5V19C17 20.1046 16.1046 21 15 21H9C7.89543 21 7 20.1046 7 19V5Z"/></svg>', 'Total de escaneamentos', 'Média de ' . esc_html(number_format($media, 1, ',', '.')) . ' por dia', $geral, $delta($geral_f, $prev_total));
  $cmp .= $linha('<svg viewBox="0 0 24 24" fill="none" stroke="#F1CB0D" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12C3 16.9706 7.02944 21 12 21M3 12C3 7.02944 7.02944 3 12 3M3 12H8M12 21C16.9706 21 21 16.9706 21 12M12 21C9.79 21 8 16.97 8 12M12 21C14.21 21 16 16.97 16 12M21 12C21 7.02944 16.9706 3 12 3M21 12H16M12 3C9.79 3 8 7.03 8 12M12 3C14.21 3 16 7.03 16 12M8 12H16"/></svg>', 'Pelo site', esc_html(number_format($pct, 1, ',', '.')) . '% do total', $site_t, $delta($site_f, $prev_site));
  $cmp .= $linha('<img src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABgAAAAYCAYAAADgdz34AAAACXBIWXMAAAsTAAALEwEAmpwYAAAAAXNSR0IArs4c6QAAAARnQU1BAACxjwv8YQUAAAAOdEVYdFNvZnR3YXJlAEZpZ21hnrGWYwAAATdJREFUeAHdVcmtwjAQHfsH6R+CknQAJXCIENVAB0AFhAqADqAahECiBOggYTkgEWI8JEYmG2YXPCleXjQz9oz9DPDtIPJkNdU7nGrxoQn3wQNgQ8PethMBuPNe5PxhBAHrWtWtEwtQdHlnBv6+bNV2S4ln2Bv2JrbbJO/OzRL1DwvcCect5Khkc0qL7PxWWBVvKfuKB3gJ5AAeNu74vwR3AlMk+0JoYsALM6CUdKhWWKymhYSxyHku7x/CnrGRoC4LN9P7wEgTHgLpGvbayfyNK8pabR6y7N5a5B8PgDqFtz38UFaeGCDSKQfCG2qiZrkT3VGxVdwBaWCLOhVof+WTIVU7zhqoQdKpHR7JM3cNHynyzZqUpkECiRTlaVL8pp7nKRokQCAFkSbVQf3p5Csng1wN+locAXOsiYkl8BNdAAAAAElFTkSuQmCC" alt="">', 'Tabloide', esc_html(number_format($geral_f > 0 ? 100 - $pct : 0, 1, ',', '.')) . '% do total', $outr_t, $delta($outr_f, $prev_outros));
  $cmp .= $linha('<svg viewBox="0 0 24 24" fill="none" stroke="#F1CB0D" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 9V5M7 9C7 11.7614 9.23858 14 12 14C14.7614 14 17 11.7614 17 9M7 9H5C3.89543 9 3 8.10457 3 7C3 5.89543 3.89543 5 5 5H7M7 5C7 3.89543 7.89543 3 9 3H15C16.1046 3 17 3.89543 17 5M17 5V9M17 5H19C20.1046 5 21 5.89543 21 7C21 8.10457 20.1046 9 19 9H17M10 14V16C10 18 7 18 7 21M7 21H6M7 21H17M14 14V16C14 18 17 18 17 21M17 21H18"/></svg>', 'Melhor dia', esc_html($melhor['dia']), $melhor['n'], '<span class="dl nd">pico</span>');

  // ---- rosca em SVG: passe o mouse numa fatia (ou na legenda) para ver o detalhe no centro ----
  $pizza = function ($itens, $centro, $sub) {
    $tot = 0;
    foreach ($itens as $it) $tot += $it[1];
    if ($tot <= 0) return '<div class="vz">Sem dados no período</div>';
    $vis = [];
    foreach ($itens as $it) if ($it[1] > 0) $vis[] = $it;
    $gap  = count($vis) > 1 ? 0.5 : 0;
    $acum = 0;
    $k    = 0;
    $arcs = '';
    $leg  = '';
    foreach ($vis as $it) {
      $k++;
      $p     = $it[1] / $tot * 100;
      $qtd   = (int) round($it[1]);
      $curto = isset($it[3]) ? $it[3] : $it[0];
      $arcs .= '<g class="sl k' . $k . '"><circle cx="100" cy="100" r="70" pathLength="100" transform="rotate(-90 100 100)" stroke="' . esc_attr($it[2]) . '"'
        . ' stroke-dasharray="' . round(max(0.05, $p - $gap), 3) . ' 100" stroke-dashoffset="-' . round($acum + $gap / 2, 3) . '"'
        . ' style="animation-delay:' . round(0.3 + $k * 0.12, 2) . 's"><title>' . esc_html($it[0]) . ': ' . $qtd . ' (' . number_format($p, 1, ',', '.') . '%)</title></circle>'
        . '<g class="ct"><text class="cn" x="100" y="82" text-anchor="middle">' . esc_html($curto) . '</text>'
        . '<text class="cv" x="100" y="108" text-anchor="middle">' . $qtd . '</text>'
        . '<text class="cp" x="100" y="126" text-anchor="middle">' . number_format($p, 1, ',', '.') . '%</text></g></g>';
      $acum += $p;
      $leg .= '<li class="k' . $k . '"><i style="background:' . esc_attr($it[2]) . '"></i><span>' . esc_html($it[0]) . '</span><b>'
        . $qtd . ' <small>' . number_format($p, 1, ',', '.') . '%</small></b>'
        . '<s><u style="width:' . round($p, 2) . '%;background:' . esc_attr($it[2]) . '"></u></s></li>';
    }
    return '<div class="pz"><div class="pw"><svg viewBox="0 0 200 200" role="img" aria-label="Gráfico de rosca">'
      . '<g class="cd"><text class="t1" x="100" y="106" text-anchor="middle">' . esc_html($centro) . '</text>'
      . '<text class="t2" x="100" y="124" text-anchor="middle">' . esc_html($sub) . '</text></g>'
      . $arcs . '</svg></div><ul class="lg">' . $leg . '</ul></div>';
  };
  $curtos = ['sem_origem' => 'Tabloide', 'site' => 'Site (QR)', 'site-selo' => 'Selos lojas', 'loja' => 'Loja',
             'impresso' => 'Impresso', 'campanha' => 'Campanha', 'outras' => 'Outras', 'app' => 'App', 'avaliacao' => 'Avaliação'];
  $it_origem = [];
  foreach ($cur['orig'] as $o => $n) {
    $it_origem[] = [isset($nomes[$o]) ? $nomes[$o] : $o, $n, isset($cores[$o]) ? $cores[$o] : '#9AA3AD', isset($curtos[$o]) ? $curtos[$o] : $o];
  }
  $pz_site   = $pizza([['Site', $site_f, $c_site], ['Tabloide', $outr_f, $c_outros]], number_format($pct, 1, ',', '.') . '%', 'do site');
  $pz_origem = $pizza($it_origem, (string) $geral, 'total');
  $pz_os     = $pizza([['iOS', $cur['os']['ios'], $c_os['ios']], ['Android', $cur['os']['android'], $c_os['android']],
                       ['Outro (desktop/outros)', $cur['os']['outro'], $c_os['outro'], 'Outro']], (string) $geral, 'total');

  // marcas de "estimado": o que depende de cruzar origem x sistema
  $est_orig = ($fs !== '');
  $est_os   = ($fo !== '');
  $tag = ' <small class="par">estimado</small>';

  // ---- tabela ----
  $linhas = '';
  foreach (array_reverse($dias, true) as $dia => $x) {
    $linhas .= '<tr><td>' . esc_html(wp_date('d/m/Y', strtotime($dia) + 43200)) . '</td>'
      . '<td>' . (int) round($x['total']) . '</td><td>' . (int) round($x['site']) . '</td><td>' . (int) round($x['outros']) . '</td>'
      . '<td>' . ($x['total'] > 0 ? round($x['site'] / $x['total'] * 100) . '%' : '-') . '</td>'
      . '<td>' . (int) round($x['ios']) . '</td><td>' . (int) round($x['android']) . '</td><td>' . (int) round($x['outro']) . '</td></tr>';
  }

  // ---- links e filtros ----
  $base_url = home_url('/');
  $filtros_url = ['ver_contagem_qr' => 1, 'tema' => $tema];
  if ($fo !== '') $filtros_url['origem'] = $fo;
  if ($fs !== '') $filtros_url['sistema'] = $fs;

  $link = function ($mod) use ($base_url, $tema, $fo, $fs, $de, $ate) {
    $q = ['ver_contagem_qr' => 1, 'tema' => $tema, 'origem' => $fo, 'sistema' => $fs, 'de' => $de, 'ate' => $ate];
    foreach ($mod as $k => $v) $q[$k] = $v;
    foreach ($q as $k => $v) if ($v === '') unset($q[$k]);
    return esc_url(add_query_arg($q, $base_url));
  };
  $ico_sol  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
  $ico_lua  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>';
  $ico_mais = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>';
  $ico_cal  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>';
  $ico_seta = '<svg class="sx" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>';
  $ico_org  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>';
  $ico_sis  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>';
  $rot_tema = $escuro ? 'Mudar para o tema claro' : 'Mudar para o tema escuro';
  $btn_tema = '<a class="b tm" href="' . $link(['tema' => ($escuro ? 'claro' : 'escuro')]) . '" title="' . esc_attr($rot_tema) . '" aria-label="' . esc_attr($rot_tema) . '">' . ($escuro ? $ico_sol : $ico_lua) . '</a>';

  // lista de valores de um filtro (cada item é um link; o ativo fica marcado)
  $lista = function ($chave, $itens, $atual) use ($link) {
    $o = '<ul class="ops">';
    foreach ($itens as $k => $lb) {
      $on = ($atual === $k);
      $o .= '<li><a class="' . ($on ? 'on' : '') . '" href="' . $link([$chave => ($on ? '' : $k)]) . '">' . esc_html($lb) . '</a></li>';
    }
    return $o . '</ul>';
  };
  $pop = '<div class="pop"><div class="ph">Selecione um filtro</div><div class="tiles">'
    . '<details class="tl"' . ($fo !== '' ? ' open' : '') . '><summary><i>' . $ico_org . '</i><span>Origem</span></summary>' . $lista('origem', $nomes_filtro, $fo) . '</details>'
    . '<details class="tl"' . ($fs !== '' ? ' open' : '') . '><summary><i>' . $ico_sis . '</i><span>Sistema</span></summary>' . $lista('sistema', $sistemas, $fs) . '</details>'
    . '</div><a class="rd" href="' . $link(['origem' => '', 'sistema' => '']) . '">Redefinir todos os filtros</a></div>';
  $chips = '';
  if ($fo !== '') $chips .= '<span class="chip"><b>Origem</b> ' . esc_html($nomes_filtro[$fo]) . '<a href="' . $link(['origem' => '']) . '" aria-label="Remover filtro de origem">&times;</a></span>';
  if ($fs !== '') $chips .= '<span class="chip"><b>Sistema</b> ' . esc_html($sistemas[$fs]) . '<a href="' . $link(['sistema' => '']) . '" aria-label="Remover filtro de sistema">&times;</a></span>';

  $pre = '';
  $rot_atalho = '';
  foreach ($atalhos as $k => $a) {
    $ativo = ($de === $a[1] && $ate === $hoje);
    if ($ativo) $rot_atalho = ($k === 'tudo') ? 'Todo o período' : 'Últimos ' . $a[0];
    $pre .= '<a class="' . ($ativo ? 'on' : '') . '" href="' . $link(['de' => $a[1], 'ate' => $hoje]) . '">' . esc_html($a[0]) . '</a>';
  }
  if ($rot_atalho === '') $rot_atalho = 'Período personalizado';
  $form_data = '<form method="get" action="' . esc_url($base_url) . '">'
    . '<input type="hidden" name="ver_contagem_qr" value="1"><input type="hidden" name="tema" value="' . esc_attr($tema) . '">'
    . ($fo !== '' ? '<input type="hidden" name="origem" value="' . esc_attr($fo) . '">' : '')
    . ($fs !== '' ? '<input type="hidden" name="sistema" value="' . esc_attr($fs) . '">' : '')
    . '<input type="date" name="de" value="' . esc_attr($de) . '"><span>até</span>'
    . '<input type="date" name="ate" value="' . esc_attr($ate) . '"><button type="submit">Aplicar</button></form>';
  $meses = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
  $fmt_dm = function ($d) use ($meses) { return (int) substr($d, 8, 2) . ' de ' . $meses[(int) substr($d, 5, 2) - 1] . '. de ' . substr($d, 0, 4); };
  $data_box = '<details class="dd"><summary>' . $ico_cal . '<span><small>' . esc_html($rot_atalho) . '</small><b>' . esc_html($fmt_dm($de) . ' - ' . $fmt_dm($ate)) . '</b></span>' . $ico_seta . '</summary>'
    . '<div class="pop dp"><div class="pre">' . $pre . '</div>' . $form_data . '</div></details>';
  $fbar = '<div class="fbar"><div class="fl"><details class="fd"><summary>' . $ico_mais . 'Adicionar filtro</summary>' . $pop . '</details>' . $chips . '</div>'
    . '<div class="fr">' . $data_box . '</div></div>';

  $filtrando = ($fo !== '' || $fs !== '');
  $aviso = '';
  if ($filtrando) {
    $partes = [];
    if ($fo !== '') $partes[] = 'origem <b>' . esc_html($nomes_filtro[$fo]) . '</b>';
    if ($fs !== '') $partes[] = 'sistema <b>' . esc_html($sistemas[$fs]) . '</b>';
    $nota = '';
    if ($fo !== '' && $fs !== '') {
      $nota = 'Origem e sistema são registrados separados, então o cruzamento entre eles é uma <b>estimativa</b> pela proporção de cada dia.';
    } elseif ($fs !== '') {
      $nota = 'Com filtro de sistema, as divisões por origem (site, tabloide e "Por origem") são <b>estimadas</b> pela proporção de cada dia.';
    } else {
      $nota = 'Com filtro de origem, a divisão "Por sistema" é <b>estimada</b> pela proporção de cada dia.';
    }
    $limpar = esc_url(add_query_arg(['ver_contagem_qr' => 1, 'tema' => $tema, 'de' => $de, 'ate' => $ate], $base_url));
    $aviso = '<div class="aviso"><span>Filtrando por ' . implode(' e ', $partes) . '. ' . $nota . '</span><a href="' . $limpar . '">Limpar filtros</a></div>';
  }

  $css = ':root{--bg:#0a0f0c;--card:#121a15;--card2:#161f19;--tx:#eef4f0;--mut:#8a9d90;--bd:#223027;--ln:#1c2820;--vd:#4CB574;--am:#F1CB0D;--sh:0 10px 30px rgba(0,0,0,.35);--up:#4ade80;--dn:#f87171;color-scheme:dark}html[data-tema=claro]{--bg:#eef3f0;--card:#fff;--card2:#f8fbf9;--tx:#1c2a21;--mut:#5b6b61;--bd:#d9e2dc;--ln:#e9efeb;--vd:#24723B;--am:#d4a900;--sh:0 10px 30px rgba(20,60,35,.10);--up:#16a34a;--dn:#dc2626;color-scheme:light}@property --n{syntax:"<integer>";inherits:false;initial-value:0}@property --p{syntax:"<percentage>";inherits:false;initial-value:0%}@keyframes up{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}@keyframes draw{from{stroke-dashoffset:1}to{stroke-dashoffset:0}}@keyframes fade{from{opacity:0}to{opacity:1}}@keyframes sweep{from{--p:0%}to{--p:100%}}@keyframes cnt{from{--n:0}}@keyframes wid{from{transform:scaleX(0)}to{transform:scaleX(1)}}@keyframes pop{from{opacity:0;transform:scale(.7)}to{opacity:1;transform:none}}*{box-sizing:border-box}body{margin:0;color:var(--tx);font:14.5px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:radial-gradient(900px 420px at 10% -10%,rgba(76,181,116,.13),transparent 60%),var(--bg);min-height:100vh}.w{max-width:1180px;margin:0 auto;padding:26px 18px 60px}.top{display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between;margin-bottom:24px;animation:up .5s both}.ttl{display:flex;align-items:center;gap:12px}.logo{width:42px;height:42px;border-radius:13px;background:linear-gradient(135deg,#24723B,#4CB574);display:flex;align-items:center;justify-content:center;font-weight:800;color:#fff;font-size:15px;box-shadow:0 6px 16px rgba(36,114,59,.45)}.logo img{display:block;width:27px;height:auto}.ttl h1{margin:0;font-size:21px;letter-spacing:-.2px}.ttl p{margin:0;color:var(--mut);font-size:13px}.bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.b{padding:7px 14px;border-radius:999px;background:var(--card);color:var(--mut);text-decoration:none;border:1px solid var(--bd);font-weight:600;font-size:13px;transition:.2s}.b:hover{color:var(--tx);border-color:var(--vd)}.b.on{background:var(--tx);color:var(--bg);border-color:var(--tx)}.b.tm{width:36px;height:34px;padding:0;display:inline-flex;align-items:center;justify-content:center;color:var(--am)}.b.tm svg{width:18px;height:18px}.b.tm:hover{transform:rotate(18deg);color:var(--am);border-color:var(--am)}html[data-tema=claro] .b.tm{color:#5b6b61}form{display:flex;gap:6px;align-items:center;flex-wrap:wrap}form input,form select{padding:6px 9px;border:1px solid var(--bd);border-radius:10px;font:inherit;font-size:13px;background:var(--card);color:var(--tx)}form span{color:var(--mut);font-size:13px}form button{padding:7px 15px;border:0;border-radius:10px;background:var(--am);color:#1a1a00;font-weight:800;font-size:13px;cursor:pointer}.main{display:grid;grid-template-columns:minmax(0,1.85fr) minmax(290px,1fr);gap:20px;margin-bottom:20px}.card{background:linear-gradient(180deg,var(--card2),var(--card));border:1px solid var(--bd);border-radius:18px;padding:20px 22px;box-shadow:var(--sh);animation:up .6s both}.main .card:nth-child(1){animation-delay:.08s}.main .card:nth-child(2){animation-delay:.16s}.ch{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:10px}.card h2{margin:0;font-size:15px;font-weight:700}.leg{display:flex;gap:16px;font-size:12.5px;color:var(--mut)}.leg i{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:6px}.chart{width:100%;height:auto;display:block;overflow:visible}.gl{stroke:var(--ln);stroke-width:1;stroke-dasharray:3 5}.ax{fill:var(--mut);font-size:11px}.ln{fill:none;stroke-width:2.6;stroke-linecap:round;stroke-linejoin:round;stroke-dasharray:1;stroke-dashoffset:1;animation:draw 1.8s .3s cubic-bezier(.3,.7,.2,1) forwards}.ar{opacity:0;animation:fade 1.2s 1.2s forwards}.hv rect.hit{fill:transparent}.hv:hover rect.hit{fill:rgba(255,255,255,.05)}html[data-tema=claro] .hv:hover rect.hit{fill:rgba(0,0,0,.05)}.hv .tip{opacity:0;pointer-events:none;transition:.12s}.hv:hover .tip{opacity:1}.hv .dt{opacity:0;transition:.12s}.hv:hover .dt{opacity:1}.tipbg{fill:var(--tx)}.tipt{fill:var(--bg);font-size:11.5px}.tipt.b{font-weight:700}.cmp h2{margin-bottom:6px}.row{display:flex;align-items:center;gap:12px;padding:13px 0;border-bottom:1px solid var(--ln);animation:up .5s both}.row:nth-of-type(1){animation-delay:.3s}.row:nth-of-type(2){animation-delay:.38s}.row:nth-of-type(3){animation-delay:.46s}.row:nth-of-type(4){animation-delay:.54s}.row .ic{width:34px;height:34px;flex:none;border-radius:11px;display:flex;align-items:center;justify-content:center;background:rgba(76,181,116,.14);font-size:16px}.row .lb{flex:1;min-width:0}.row .lb b{display:block;font-size:13.5px;font-weight:600}.row .lb small{color:var(--mut);font-size:12px}.row .vl{text-align:right}.row .vl strong{display:block;font-size:24px;line-height:1.1;font-weight:800}.dl{font-size:12px;font-weight:600}.dl.up{color:var(--up)}.dl.dn{color:var(--dn)}.dl.nd{color:var(--mut);font-weight:500}.foot{margin-top:12px;color:var(--mut);font-size:12px}.num{counter-reset:n var(--n);animation:cnt 1.4s cubic-bezier(.2,.7,.2,1) both}.num::after{content:counter(n)}.g{display:grid;grid-template-columns:repeat(auto-fit,minmax(310px,1fr));gap:20px;margin-bottom:20px}.g .card:nth-child(1){animation-delay:.3s}.g .card:nth-child(2){animation-delay:.4s}.g .card:nth-child(3){animation-delay:.5s}.pz{display:flex;flex-direction:column;align-items:center;gap:18px;margin-top:8px}.pw{position:relative;width:196px;height:196px}.lg{list-style:none;margin:0;padding:0;width:100%;font-size:13px}.lg li{display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:7px 6px;border-radius:10px;transition:.2s}.lg li:hover{background:rgba(76,181,116,.09)}.lg i{width:10px;height:10px;border-radius:50%;flex:none}.lg span{flex:1}.lg b{font-weight:700}.lg b small{color:var(--mut);font-weight:500}.lg s{flex-basis:100%;height:4px;border-radius:4px;background:var(--ln);overflow:hidden}.lg u{display:block;height:100%;border-radius:4px;transform-origin:left;animation:wid 1s .7s cubic-bezier(.2,.7,.2,1) both}@keyframes dr{from{stroke-dasharray:0 100}}.pw svg{width:100%;height:100%;display:block;overflow:visible}.pw text{fill:var(--tx);font-family:inherit;pointer-events:none}.sl circle{fill:none;stroke-width:28;animation:dr 1.2s cubic-bezier(.2,.7,.2,1) both;transition:stroke-width .2s,opacity .2s,filter .2s;cursor:pointer;pointer-events:stroke}.sl:hover circle{stroke-width:33;filter:brightness(1.15)}.pz:has(.sl:hover) .sl:not(:hover) circle{opacity:.38}.cd{animation:pop .6s 1s backwards;transition:opacity .15s}.cd .t1{font-size:27px;font-weight:800}.cd .t2{font-size:11px;fill:var(--mut)}.ct{opacity:0;transition:opacity .15s}.sl:hover .ct{opacity:1}.ct .cn{font-size:11px;fill:var(--mut)}.ct .cv{font-size:27px;font-weight:800}.ct .cp{font-size:12.5px;font-weight:700;fill:var(--vd)}.pz:has(.sl:hover) .cd,.pz:has(li:hover) .cd{opacity:0}.pz:has(.sl.k1:hover) li.k1,.pz:has(li.k1:hover) li.k1{background:rgba(76,181,116,.15)}.pz:has(li.k1:hover) .sl.k1 circle{stroke-width:33;filter:brightness(1.15)}.pz:has(li.k1:hover) .sl.k1 .ct{opacity:1}.pz:has(li.k1:hover) .sl:not(.k1) circle{opacity:.38}.pz:has(.sl.k2:hover) li.k2,.pz:has(li.k2:hover) li.k2{background:rgba(76,181,116,.15)}.pz:has(li.k2:hover) .sl.k2 circle{stroke-width:33;filter:brightness(1.15)}.pz:has(li.k2:hover) .sl.k2 .ct{opacity:1}.pz:has(li.k2:hover) .sl:not(.k2) circle{opacity:.38}.pz:has(.sl.k3:hover) li.k3,.pz:has(li.k3:hover) li.k3{background:rgba(76,181,116,.15)}.pz:has(li.k3:hover) .sl.k3 circle{stroke-width:33;filter:brightness(1.15)}.pz:has(li.k3:hover) .sl.k3 .ct{opacity:1}.pz:has(li.k3:hover) .sl:not(.k3) circle{opacity:.38}.pz:has(.sl.k4:hover) li.k4,.pz:has(li.k4:hover) li.k4{background:rgba(76,181,116,.15)}.pz:has(li.k4:hover) .sl.k4 circle{stroke-width:33;filter:brightness(1.15)}.pz:has(li.k4:hover) .sl.k4 .ct{opacity:1}.pz:has(li.k4:hover) .sl:not(.k4) circle{opacity:.38}.pz:has(.sl.k5:hover) li.k5,.pz:has(li.k5:hover) li.k5{background:rgba(76,181,116,.15)}.pz:has(li.k5:hover) .sl.k5 circle{stroke-width:33;filter:brightness(1.15)}.pz:has(li.k5:hover) .sl.k5 .ct{opacity:1}.pz:has(li.k5:hover) .sl:not(.k5) circle{opacity:.38}.pz:has(.sl.k6:hover) li.k6,.pz:has(li.k6:hover) li.k6{background:rgba(76,181,116,.15)}.pz:has(li.k6:hover) .sl.k6 circle{stroke-width:33;filter:brightness(1.15)}.pz:has(li.k6:hover) .sl.k6 .ct{opacity:1}.pz:has(li.k6:hover) .sl:not(.k6) circle{opacity:.38}.pz:has(.sl.k7:hover) li.k7,.pz:has(li.k7:hover) li.k7{background:rgba(76,181,116,.15)}.pz:has(li.k7:hover) .sl.k7 circle{stroke-width:33;filter:brightness(1.15)}.pz:has(li.k7:hover) .sl.k7 .ct{opacity:1}.pz:has(li.k7:hover) .sl:not(.k7) circle{opacity:.38}.pz:has(.sl.k8:hover) li.k8,.pz:has(li.k8:hover) li.k8{background:rgba(76,181,116,.15)}.pz:has(li.k8:hover) .sl.k8 circle{stroke-width:33;filter:brightness(1.15)}.pz:has(li.k8:hover) .sl.k8 .ct{opacity:1}.pz:has(li.k8:hover) .sl:not(.k8) circle{opacity:.38}.vz{padding:60px 0;text-align:center;color:var(--mut)}table{width:100%;border-collapse:collapse;font-size:13.5px}th,td{padding:10px 10px;text-align:right;border-bottom:1px solid var(--ln)}th:first-child,td:first-child{text-align:left}th{color:var(--mut);font-weight:600;font-size:11.5px;text-transform:uppercase;letter-spacing:.5px;position:sticky;top:0;background:var(--card)}tbody tr{transition:.15s}tbody tr:hover{background:rgba(76,181,116,.08)}.tw{max-height:380px;overflow:auto;margin-top:8px}.nota{margin-top:16px;color:var(--mut);font-size:12px}@media (max-width:900px){.main{grid-template-columns:1fr}}@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}.ln{stroke-dashoffset:0}.ar{opacity:1}}.aviso{display:flex;justify-content:space-between;gap:14px;align-items:center;flex-wrap:wrap;margin-bottom:20px;padding:12px 16px;border:1px dashed var(--bd);border-radius:14px;background:var(--card);color:var(--mut);font-size:13px;animation:up .5s both}.aviso b{color:var(--tx)}.aviso a{color:var(--tx);font-weight:600;text-decoration:underline}.par{display:inline-block;margin-left:6px;padding:1px 7px;border:1px solid var(--bd);border-radius:20px;font-size:10px;font-weight:600;color:var(--mut);vertical-align:middle;text-transform:uppercase;letter-spacing:.04em}.row .ic svg,.row .ic img{width:20px;height:20px;display:block}.fbar{position:relative;z-index:30;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:26px;animation:up .55s both}.fl,.fr{display:flex;flex-wrap:wrap;gap:10px;align-items:center}details>summary{list-style:none;cursor:pointer}details>summary::-webkit-details-marker{display:none}.fd,.dd{position:relative}.fd>summary{display:inline-flex;align-items:center;gap:8px;padding:9px 16px;border:1px dashed var(--vd);border-radius:10px;background:var(--card);color:var(--tx);font-weight:600;font-size:13px;transition:.2s}.fd>summary:hover,.fd[open]>summary{background:var(--card2);box-shadow:0 0 0 1px var(--vd)}.fd>summary svg{width:16px;height:16px}.dd>summary{display:inline-flex;align-items:center;gap:12px;padding:8px 14px;border:1px solid var(--bd);border-radius:10px;background:var(--card);color:var(--tx);transition:.2s}.dd>summary:hover,.dd[open]>summary{border-color:var(--vd)}.dd>summary>svg{width:18px;height:18px;color:var(--mut)}.dd>summary span{display:flex;flex-direction:column;line-height:1.25}.dd>summary small{font-size:10.5px;color:var(--mut)}.dd>summary b{font-size:13px}.dd>summary .sx{transition:transform .2s}.dd[open]>summary .sx{transform:rotate(180deg)}.pop{position:absolute;top:calc(100% + 8px);left:0;z-index:40;width:min(560px,92vw);background:var(--card);border:1px solid var(--bd);border-radius:14px;box-shadow:0 18px 40px rgba(0,0,0,.4);animation:up .25s both}.pop.dp{left:auto;right:0;width:min(380px,92vw);padding:14px}.ph{padding:14px 16px;border-bottom:1px solid var(--bd);font-weight:700;font-size:14px}.tiles{display:grid;grid-template-columns:1fr 1fr;gap:12px;padding:14px 16px}.tl{border:1px solid var(--bd);border-radius:12px;background:var(--card2)}.tl[open]{grid-column:1/-1}.tl>summary{display:flex;flex-direction:column;align-items:center;gap:10px;padding:18px 10px;font-weight:600;font-size:13px}.tl[open]>summary{flex-direction:row;justify-content:center;padding:12px 10px}.tl>summary:hover{border-color:var(--vd)}.tl>summary i{width:42px;height:42px;border-radius:11px;display:flex;align-items:center;justify-content:center;background:rgba(76,181,116,.14);color:var(--tx)}.tl>summary i svg{width:20px;height:20px}.ops{list-style:none;margin:0;padding:6px 12px 14px;display:flex;flex-wrap:wrap;gap:8px}.ops a{display:block;padding:6px 12px;border:1px solid var(--bd);border-radius:999px;color:var(--mut);text-decoration:none;font-size:12.5px;font-weight:600;transition:.2s}.ops a:hover{color:var(--tx);border-color:var(--vd)}.ops a.on{background:var(--tx);color:var(--bg);border-color:var(--tx)}.rd{display:block;margin:0 16px 16px;padding:8px;border:1px solid var(--bd);border-radius:8px;background:var(--card2);color:var(--mut);text-align:center;text-decoration:none;font-size:12.5px}.rd:hover{color:var(--tx);border-color:var(--vd)}.chip{display:inline-flex;align-items:center;gap:6px;padding:7px 8px 7px 12px;border:1px solid var(--bd);border-radius:999px;background:var(--card);font-size:12.5px}.chip b{color:var(--mut);font-weight:600}.chip a{display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:50%;color:var(--mut);text-decoration:none;font-size:15px;line-height:1}.chip a:hover{background:var(--dn);color:#fff}.pre{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}.pre a{padding:6px 12px;border:1px solid var(--bd);border-radius:999px;color:var(--mut);text-decoration:none;font-size:12.5px;font-weight:600}.pre a:hover{color:var(--tx);border-color:var(--vd)}.pre a.on{background:var(--tx);color:var(--bg);border-color:var(--tx)}';

  $html  = '<!doctype html><html lang="pt-BR" data-tema="' . esc_attr($tema) . '"><head><meta charset="utf-8">'
    . '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
    . '<title>Contagem do QR code</title><style>' . $css . '</style></head><body><div class="w">'
    . '<div class="top"><div class="ttl"><div class="logo"><img src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAMgAAADXCAYAAABf2B7QAAAACXBIWXMAAAsTAAALEwEAmpwYAAAAAXNSR0IArs4c6QAAAARnQU1BAACxjwv8YQUAAAAOdEVYdFNvZnR3YXJlAEZpZ21hnrGWYwAAF5RJREFUeAHtne112zjThm/v2f9xKlikgrUrWKaCTSqIUsFmK4hSQfxUYKWCeCswU0HyViCkgjgVzIsxwJim9UGA4AAQcZ3DSHYkmaRwYzCDweAMBUFEyjxcmOPcPT4zh3IH3O/Pd7z1zh3a/cyP383xzf3+29nZ2R0qlQFnyBQjBm7or2CF8BesCM4xHywWbY4v5miNYL6hsniyEogRRQMrir/xYBVSwRalNcd/sILRqCyO5ALpieIN5rUQU2nN8ckcN3U4VpkdFoY5bqk8fpjjmqw/VKnExTSslTm2dBpcUxVKJQZkLcZXOk2uqQrlJJndB3EN59ocDU6ftfFPPqByMswqECOOd+bhPfJ2vmOjzfGyRr1Og98wA0YY5+b4bJ5+xLLEwShzbM31v0eleKJbENMweGKPxaFQ2Zjj3xoWLpeoAjHi4LmMKyzPahxCow65iiXaEMsNKTao4hiizHFbo1xlEsWCOHGsUTmERrUkxTFZIFUcXmhUkRTFJIFUcQShUUVSDMECcXMcH1EJgVPpX9boVv4ECcSFcr8iL3gBVLcwqo8yxx/IjysjkH9RyRpvgbhozC3SznPwoibuhVvY1YD62BvILsC6cAen1/+J9BE3niO5QuV0oHQJhy0P61xDj3UtK/e5qeDUeYXKaWC+zPckz5bsoqo5r0tROuHnNlSthGC+yAuS54oiWowR1/iO0rBGpWxIfpHTCgkg2xFsSZY61CoZkh9arZAQskOuLclyi0p5uMYiyTtkAKUZUjaolAXJFla4RkaQvE+yRaUcyIZBxRoHZTgOJ/nKKytUyoBkx+ErZAjZYhOSVCuSEXtn0l2DlRryaDOj/AKZQtaBbiDHa3M/bpAB9LgeMj//Aw81kNWBt+re40/3eH+UVNb1kEC4J1OQYWNu2ltkClnnWTLKxKVOX0IYsjl2DWwaDj9XmC8d55s77tOGchXNToEIWw/mMvdexdyTH5DN3eJs3xYzQg8Fwv9yjylz0zSsYPKvhUyyjmkRY26ys/qSzJLESLbiTAllX2/JBonyWsJN8vMeRWSzkryzzrPrMRMzWRjv3eeWxjUlinDuKtqwhixZOKMjkB4CdsOfSZDt8DbmKVvqNcosqrGCrTV2S8KTqbsE8hdkKSKi4Vb/tZDlDQIhZzFgF7blvrXEWBrYCjFiFuWRQMwf5R5LQY7Stj77P8jC6S7eDZtsuk7JFuMYK1iL8nFuoQwtyGST7skXlEULWbyGWW44xeHopZR85Y7g1nXsszAUiPTwSqMsUgwHR30nZKta8nCqwbJQ5vhMM9VC/jUPQvKTYczssf7YkPx8yJ25R88PvYCHGrC96dLRiFxSqW9BpIdXTDEpBz00ZDnfN852jjhbjSoOi0LkMq99gfwJWe4KrQsl7agzzfAXrhGwOC5Q6aPMwfUFotyXe4G4SEkDWVI0tBgkt3qUR+mlnOH2/NX5ZZPoLEiKXqhE68FIn/cHY2k33Q9VHF5spk4sphSIRplIWhAWx7r7oYojiM9ThludQBrIUy3IYW6qOKLAw63PoY777+4xRe1ajQLhEKK52ZgZbY7h+pgct7XjzuLn4HfPkN8kpYKNbl36BoY6gdQhlh98k+dqBBqDyu9uniNltIrPhYMqN3DrNo7NNbhhTRf84SN1LWQFm2HgtzCP0pS3ISq4xI05d03zsRr8rVTVHpmWbJp/lIbtPmtDafGbMyL5dQ4dxcbvab7FRleDv8O5VSnWb1zTjEmA7rpSCcWriiU76aNfHJlSnXTmJ+Kj8XQtDjvlksMSDTu8ezvnklf+bHOszNMXSJCZAI/l5CkFUjJziPvtwO/g5DsFOTh8fSmZG+dE+BLyk688aho11EomkML36IstkE2/YbohwBpyJNsSzlmTS8gvJXhPI3wrFkhuIbkSiNmQtDk+DH4nmVWtkcd+ia8ha0m43R+1IiyQZ6ik5FPfmpKNYinIwKLIQRzdkubXkPVN3x9z2H9DGkp20BmNOOj+bLljloU/e/iQ01DXncsHyHLwfrNAUpT8LF0gsXjUGIQdc53jBqLunDTkWB2yIqksSMU20E33g/uSVpBDuqf2IRsrUodY6fg0+PkVZK3HBpnizk2yjbzaF9FK5aTPMdEmSYwvbzP4+R/I0SJ/PkGOvRGtGuYNY6pANgkjV4xk4wvlBrLs7KCqD5KGYQOVtB53JVSScecoOcy6L+o9/GX1QeTRg1lzTtqUTNwsqVjff5DlyRr2VAL5geXSDn72S7+O//dzpoUsT5z1OsSSZzi8kq5m2aIcWsjC4nhkzatAZBkOrxoIJ4sWtT+gDWRID8cfDbNSCeQ7lkk7+HkFWUorFs5IC/pV/4dqQWQZOp11L5bjSBcYPKfeatdUAlnq3EvbPXGpJQqyaJRHClE33ZNUAlliiv1ws6AG8pRoQZILpOZFyTAc/7+CPCV+1ynO+dfQlwWSIi8qRYp9TBT8aQc/S1fTZzQKI1Ek69eWE9VJl0N3T9xklIIspW43waToxBv+p/ogMtwN5h8kU0t+nQPKJYUfcv8d1SiWDMNQZQN5Sp57SiFuxf+wQJacFxWKr8CHX3AKC1IyGvLc+4ipolilWxDf8x8OEVIMMbcol6QWJAVLG2INBZLCgpS8ijOJ/8SRLBbIUvOipqDgR7+kKHcOKTqIkp30VOd+kSzMSzNWDxfAt4Hr3nOFii+pBHLOAtGo+OLlQwyKs6UaXmqUi0YaVEqBlOyH+Jy7HvysUCmFP1ggqRLYShaIQjiprrvm3AWQ0oIolItPI/8+4b0xKVYgCesHv/jN5efU3mUkNH3rOIVKKTzrolgphlmlDrGWNoezZM47gUgva7z/4yiTqRYkxZ70jEbFm5QWJFVDmYqCHyWneOREkgntTiA3kOc5ysR3oVPpi8OWzP08SLf9lbRCU6yoi8HUIVYSwRS+aWoy+qkm0lZEoTBcBKs66QsipUBKzMeq6zgWRl8g7KhLz4eU1uAalEmd5wrkl0CcHyIdzVIoC+lKiLGoAglkmO4uvR9Dg0JIVAmxkpihQDaQ7W1K6pEbVBbHI4EkGGadF+Sov0G51MhbILtWFErvUf0KmeNE3KBcqkDCuHsikASbJzbInwaVJXK3b036/yBHCX7Ie1RSk6Qa5z6BXEHOiuzcfjcXIuxhPkzKrMmLYSQZJu4UiHPWJTebz7mHPgnrUXgVmWQcKvtzBTmaHL9Ac04sDoW41Dpk5fB9r0Bc9qekL5JVT+0Eu8Z0FCrFcqxw3BpyvsgqM1/kFpEYbE6vkYZiQ70pRxcHBeJ8EUkrcp3DUMucw0fE7fn7jTNZlUBUfNmOKT3KvoiGDMocnwc9rijO73iHuPSzlmvioD8Kafh5VCDOiryFHNyYvqawJM5yrBEf1XuukQaFii93o4pXu9l1yaGWMsetm4OYHRajOb4ivuXoUL3nGhVfFNKgR1d3NyLhxiOZyKhgfZLZ/BIeyrkhFYtjzsVbqnuScG24QrkkK/jtu/3Ba8iPoVfm2JqGfG9RYoilJwye1V5j/i9gmE5T50L8SFau9XefV3PvZxoWiyRaCNSDxh3cwNmSfYEdrvBzva9n7m1Yw+9lK/En5JMPWZDnvW2Y+Zyl64KVWoeMSbI0m3cm9hKIe1Nrvmx22q+RjgsMbpo5p+6p7v1aIR/4fFv3XEOeUuuQMSkSFe/diaAdpoxINpBfNzIW1Ttyoi9o6bX/TLUgftwPg4O3YDMiWSNfkeRIv1BeLRY+koR7OoZbkA4nkn9RGUO/oqKGfLBDoUyS+B9ww+HJm3gakfBMe4roVmm03ZNEJZZKTXlPZfmmW5AO84XfmIdL1EmwfXxw1rZP3XJiHA3k+dZFHKNtA+3CrCwSyRn33LlP09khDuYG8qQarkwhRZHzL92TaAJhWHVuxp3DwBrLRpvj0kX8dpGi1KtCeaQQ9a/OK6pAOlyjWLI14eu+PJRWksgPKSrUm6qavss9vGcWgbg/0lkTjt5Irm9PiTbHS77u3qz5IWqp18M0kOfRdzKbQDq4FzXHyjx9id7Y7sRgMfCc0GW/9xnBBrKolGttAvgb8jzyDWcXSAc3HHM0OC2hdMJ4wY74SKvxC/f6FrKU5Kg3kKft/yAmkI6eUEoeek0SxgDpYVYRAjGW7hXk+W/oN4oLpKM39GKhcNQrd6vS1QpjH+N5BGF0bCAbzUoxbAkhhUA2w1+cISPcTC/fmBXSb/LJjZZF28JOHLWYCXPdPO6Varh8XS8iiXsWXDuQrkDJHXaSDVaDcMtg1yQHr4N/x6ZdOiXD/L2GZGmQMe57kOYdSoPsyj8prpAQsismF3GtxzDntyV51K5zSeaDjMENA6SGAgppkVw68IYyDffSPOVej7HZN6mbtUAcGjIk9Xmcj6MhA4sjuyGF68VXkGdv51SCQKSyXnOYRJNcW/NPhlZkjYysB1OCQCTzlZLOEbhlAy1kYHFkUzCcrJOcYh/Ig0PbKpDHpIi9D5H0RTha1CAxZJMSP0KeD2dH6pRlNQ+yD3MDf0Amq5MTLJNX/zDX+xlyYuUgyOVZooJ2ThxcRkp6uKdhr/tgEKgEC8JIpaScUx7xcM4skIreccO8dQ1VFGe9UoiD+ZDzZKkXJDuR9oPy2ILhFckj5pNQmsnAjpQ13eaBbMOVgmfVk0d4zDlckTxbmtEvIdvZ3VI6tnSK+zWSbNpJFjeSbCbBltLAncQq1j2g9MLoaHzOuwgnnSHbo3MCm3TPvjbHp4ROrIIdpyuko4Wdj+JHTuo7GFl035WCDZtz4W4OOOQw57KrusxBihEIY278Guli9zxHwdm9B4tlzwGli/QcYl8aUKpKiMfgCUHvjaBKEwjfeN7LQyE/9jWYsa9/e0h09BDxqfjDndrLkKhVUQJhyK40+4zT48Uxq+REwteeZaJhpmhYcWgEUMo8yC9cOsYNFohLaOQ1/RqVMWhMEAdTnEAciy1M5xzkKpLjaEwUB1OkQNxYcrEFs92XziJZpCUdQedzaEykVAvS9aSL3XrBFb3gTqLu0fKYrrCGRgSKFQjjSpx6h+5OCRfX52IDGhWe51jFzLEqWiCME8mi9ydx1oRFslRromGtxhqRKV4gTN2fxNKzJkuphcx0hcJbzMBJCITp7U+ypMbxhEFBvlMp8bqLzhEfWyg8iJMRCOMqyq9gh1waC8YJpYGNdp1Sp6Fhsw5msxp9iptJ98HMPK9gc7cU8ufFnPldLulxDZs8qFAebA03Z/s3JJqFkxZIhxMKH38hX2YVSJ9C7gfT1UO+kbAWu1iEQDpcL9rApl9zHSyFfBATSEfvfqyQh1hYEJxWz0GXb6lE0WdRAhniGggfF+6Rjy4RUEGWi7OEa6TpoXA4D0klkiE1essHYAWhkRmLFkjlKUYovJxAooBDEdXUTyqKVYmCVCXLIlL2q0AqQ8TKDVEBxROqQCpDJCtZNsicKpDKEEmB5B5mrk565THC1WOy3w6uWpDKI1xjlbIiLEKJiFkwVSCVXUhuTZ3NFgy7qEOsyhPcMOsH5HiZw6z5LqoFqTzBDbNayHGda8i3WpACcD16V85T9f6rKz4XvdJjgkJ1GhHXksfCWyCuDOYrTOducHyTimaQ3QNkbJTmm1uxKEYvL4oTKhuMywvrnGvOfm1jNDRzHlvI56StkbAW8mTMTdvQfHBF8Wuat/z+R/JDZCxOtpI775lxS3H4PPU+Upo9Svrnf79FHCXciiLEgogls8FWqdggEmR75i38mXsxE1u0ubJoNxixF98+zLnxMKtBeu6HknhIhdGYxqfogQGyvZw01xRvj4othRFjSLnrfC7IWs25+RF6De4cT5HVmOv3jWKlmNRZwe6hpzABd0MUwlCIDFmrIWWN2TJ9poD9F5deoK8EgTAKE0Ti3jdlQupPRITsHnkptj1m/8vbkhiRXEE27JsNvgJpkA6F8G0P1phmBRpEwoljhXRcB3Y0i6wU4yuQqD1pADweXvu8wTWGN5iGogiRFPMZbDVWSAtfh/cury4Ev7iq8qMFQg/7zqXmH/gRa7JLYQJkt1j29gFmgkOnDTzpVZXXWAg+FiSXrMvzsV/uRMd8SPD1u3H/GnkR5JMtTSQ+AmngD69v/rLj+I5pHHU0IzjmQ4IE4s5jqkPO94yr2PN8zD3m+XOEV03kzwsudN0TieTiqrwh/xne6yOfx+P60Fn5o6kfFH/GP2ioNvE8eI6kGfE3eMj0Y8TntRQ5S4Hk96+PxQoxoXFfQJ9R4UQKu8HbI5+pKD7eKScTz4OFNTowQPsn9Ph743usMBNkBbqlslghFhQ2mzp6SEL+1umYQLY0DwoeUHheVVA4mx53Np0wxPKYzN9aUTlCWY25prE+iIIfd24GdizRVrBRXMd8iI/oG4T5bRrhu2bxhB7fy7fm/j/n/UIk13tz3pwrBsfnL1Vfa1Z+H/m6Bn743hzfL3Hn68nfMdew8wJje1mF8awQxsvQRu3eN0vemOd5bMwDDxG5Q2lgzyn7Cia7GCsQ3wnCFn4o+PFzz+/Xnp/FkRz+8v4e+fpR94HCJyeDs25zxI0i+GDL1lnVYR3kfR3UM8xXWaVbgxQH8qfx/Pwt+XG14zN8HeKte9+V73tGXM+K/NlSAZUGl8ZRH4TCwoKj/Q8K8xl2hXl9w7BdhqrGeNTI1y3eeiwGsqu6vHpCj89W5G89fuz4HN8e+7r3Xt9VcxcjrikEhUp2jIli+c4gj3LQ6aEogIIfN4PPUfCfMe/PIvvOBl9M/P9dbKr1yJMxTrqvg/7tQG94gYdCBA3CGKZIrOEnskeNkZ+b84UHxwTQwJ9RYe7BfVXwQ7vHu7OMS30WBaVZYnuI68H5eTvmtEO85nfa4zMOprlQ2OTg0WgNxSug0KIymmNDrFwyeBmNp9bD1zHf5wj7DLOOWVTf0OTYckcN4tCiMpqSBPK237jJP/qlD1RI0RjPscVTvvfs58jXxVqs1qIymmMCaZAHb/slWmi6Yz5Ew4+dIqCwvKexUb8Gcagp6h4cE0jqJbY89Hi7o+fnVYUK4/nv7HB9LQ0/9lmJWWZ+KV6Kuq4Ouh97o1j0sEVyKrQ5Xg+THt15vYMfx17v26tKdxyxhronkUAoySELksr/4B6Oh0OXezKCfVPBj84xBMxBSN+bBnFoUfHi0DxIA1lYGP8zx9W+YYBzzH0aJ3/Ol5FDFH7tHFm9x3g+4jV/IA7V//Bkb21ekqnJyo2SJ8lac9wcGh+7oVXIzPtcvBhaHgrbeEa7NRQ7oYib2bi17BUPDlkQ32EEN+59IUuNh8LD3aNvif418hEH08AWhv4FC9w0aB9LxNyHjfd1Du73Oxs2+W1PUK1HADsFQjYhzzciczlXPhHFKf4Wm30diIZ/58Kvb33eQP51yr6g4s0+J933C9Zn8ybbSe50NBa15/chkaIQ8ft+R9WCBLBPIA38mC18SPOuMZ/CvlBvSENckX+6ewM/qkAC2CeQuZfYjiJwxlyKfSknG4Tx2XMm3meNt28RjYoj1hBrrpu/Rp7Wo+PJfZqwQyx/1lcPS+LzHdUJwkCeCIRmXmI7lkwd8yH7GmloWU9lji3ZXbX25nuRrRLvY22q9QhkVxTL23rMlN+To2M+RO36JSdWunUXDcJYwfolfF+7xt1FrXyji0yLShC7BNLAjzmsxwphK+a4EMMUsXIaSyw/gK1Ig2mcI85kbbUgsSD/TSVXiAiFFXKIch4B1/7jyOf5lBSai5BdfSuORz4I2ShKagd9jQDrcRZnu2hfZ5b9AXXg/9dI33tXB30CQyfdVxyIGT6kcMf8JeIQci1775nzzVLv7deiEsxQIA38iJ2+EOKYxyyZEyKQ5tB/ZrAjU/U/JjAUiG+B4ZjWY4Uwxzw0pLqLkOtRx17gRHIJm84vTRVILMh/k5wVIkAJHfMd5+J7D7ycYJLbQ4Ov4x0qcaCwTXIUIkBh25R9xQzQTHWtdvwdFkpLcdFkI2cNCW6cc8r8WmdA4yNYyj3qfqWRKVDg7P0cE5QUsBZ/yn1wf69xR1d5cgx87Ryh+uaO9qyWL41OXWGWIfSw1mOXFdCo5UPF+H9TG3GI333OGAAAAABJRU5ErkJggg==" alt="Quero-Quero PAG"></div><div><h1>Contagem do QR code</h1>'
    . '<p>Período: ' . esc_html(wp_date('d/m/Y', strtotime($de) + 43200)) . ' a ' . esc_html(wp_date('d/m/Y', strtotime($ate) + 43200)) . '</p></div></div>'
    . $btn_tema . '</div>'
    . $fbar
    . $aviso
    . '<div class="main"><div class="card"><div class="ch"><h2>Escaneamentos por dia</h2><div class="leg">'
    . '<span><i style="background:' . $c_total . '"></i>Total</span><span><i style="background:' . $c_site . '"></i>Pelo site</span></div></div>'
    . ($svg !== '' ? $svg : '<div class="vz">Sem dados no período</div>') . '</div>'
    . '<div class="card cmp"><h2>Comparar</h2>' . $cmp
    . ($tem_prev ? '<div class="foot">vs. ' . $rot_prev . ' (período anterior)</div>' : '') . '</div></div>'
    . '<div class="g"><div class="card"><h2>Site x Tabloide' . ($est_orig ? $tag : '') . '</h2>' . $pz_site . '</div>'
    . '<div class="card"><h2>Por origem' . ($est_orig ? $tag : '') . '</h2>' . $pz_origem . '</div>'
    . '<div class="card"><h2>Por sistema' . ($est_os ? $tag : '') . '</h2>' . $pz_os . '</div></div>'
    . '<div class="card"><h2>Detalhe por dia' . ($filtrando ? ' <small class="par">com filtros</small>' : '') . '</h2><div class="tw"><table><thead><tr><th>Dia</th><th>Total</th><th>Site</th><th>Tabloide</th><th>% site</th><th>iOS</th><th>Android</th><th>Outro</th></tr></thead><tbody>'
    . $linhas . '</tbody></table></div></div>'
    . '<p class="nota">"Site" soma o QR do site e os selos das lojas. "Tabloide" inclui os acessos sem origem (QRs antigos), loja física, material impresso, campanhas, app e avaliação. Origem e sistema são registrados separados; os filtros só alteram a visualização, não os dados.</p>'
    . '</div></body></html>';

  nocache_headers();
  header('Content-Type: text/html; charset=utf-8');
  echo $html;
  exit;
}, 0);
