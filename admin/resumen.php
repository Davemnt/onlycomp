<?php
/** Resumen del negocio: ingresos, costos, comisiones y ganancia. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/mercadopago.php';
require __DIR__ . '/../includes/admin_layout.php';

require_admin();
$pdo = db();

// ---- Completar comisiones de pagos viejos (antes no se guardaban) ----
if (mp_enabled()) {
    $missing = $pdo->query("
        SELECT mp_payment_id FROM orders
        WHERE status = 'aprobado' AND manual = 0 AND net_amount IS NULL AND mp_payment_id IS NOT NULL
        LIMIT 5
    ")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($missing as $pid) {
        try { mp_sync_payment((string)$pid); } catch (Throwable $ex) { error_log('Resumen: ' . $ex->getMessage()); }
    }
}

// ---- Período ----
$periods = [
    'mes'        => 'Este mes',
    'mes-pasado' => 'Mes pasado',
    '30d'        => 'Últimos 30 días',
    '90d'        => 'Últimos 90 días',
    'anio'       => 'Este año',
    'todo'       => 'Todo',
];
$p = (string)($_GET['periodo'] ?? 'mes');
if (!isset($periods[$p])) {
    $p = 'mes';
}
$today = new DateTimeImmutable('today');
$tomorrow = $today->modify('+1 day');
[$start, $end] = match ($p) {
    'mes'        => [$today->modify('first day of this month'), $tomorrow],
    'mes-pasado' => [$today->modify('first day of last month'), $today->modify('first day of this month')],
    '30d'        => [$today->modify('-29 days'), $tomorrow],
    '90d'        => [$today->modify('-89 days'), $tomorrow],
    'anio'       => [$today->setDate((int)$today->format('Y'), 1, 1), $tomorrow],
    'todo'       => [new DateTimeImmutable('2000-01-01'), $tomorrow],
};
$days = (int)$start->diff($end)->days;
$prevStart = $start->modify("-$days days");
$fmt = 'Y-m-d H:i:s';

/** Ventas aprobadas entre dos fechas, con su ganancia calculada. */
function sales_between(DateTimeImmutable $from, DateTimeImmutable $to): array
{
    $s = db()->prepare("
        SELECT o.*, COALESCE(o.unit_cost, pr.cost) AS eff_cost, COALESCE(pr.category, '') AS category,
               COALESCE(o.paid_at, o.created_at) AS sold_at
        FROM orders o LEFT JOIN products pr ON pr.id = o.product_id
        WHERE o.status = 'aprobado' AND COALESCE(o.paid_at, o.created_at) >= ? AND COALESCE(o.paid_at, o.created_at) < ?
        ORDER BY sold_at
    ");
    $s->execute([$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')]);
    $rows = $s->fetchAll();
    foreach ($rows as &$r) {
        $r['revenue'] = (int)$r['total'];
        $r['fees'] = $r['net_amount'] !== null ? max(0, (int)$r['total'] - (int)$r['net_amount']) : 0;
        $r['fee_unknown'] = $r['net_amount'] === null;
        $r['cost'] = $r['eff_cost'] !== null ? (int)$r['eff_cost'] * (int)$r['quantity'] : 0;
        $r['cost_unknown'] = $r['eff_cost'] === null;
        $r['profit'] = $r['revenue'] - $r['fees'] - $r['cost'];
    }
    return $rows;
}

function totals(array $rows): array
{
    $t = ['revenue' => 0, 'fees' => 0, 'cost' => 0, 'profit' => 0, 'count' => count($rows), 'units' => 0,
          'cost_unknown' => 0, 'fee_unknown' => 0];
    foreach ($rows as $r) {
        foreach (['revenue', 'fees', 'cost', 'profit'] as $k) {
            $t[$k] += $r[$k];
        }
        $t['units'] += (int)$r['quantity'];
        $t['cost_unknown'] += $r['cost_unknown'] ? 1 : 0;
        $t['fee_unknown'] += $r['fee_unknown'] ? 1 : 0;
    }
    $t['margin'] = $t['revenue'] > 0 ? $t['profit'] / $t['revenue'] : null;
    $t['ticket'] = $t['count'] > 0 ? (int)round($t['revenue'] / $t['count']) : 0;
    return $t;
}

$rows = sales_between($start, $end);
$now = totals($rows);
$prev = $p === 'todo' ? null : totals(sales_between($prevStart, $start));

/** Variación porcentual contra el período anterior, o null si no se puede calcular. */
function delta(?array $prev, array $now, string $key): ?float
{
    if (!$prev || $prev[$key] == 0) {
        return null;
    }
    return ($now[$key] - $prev[$key]) / abs($prev[$key]);
}

// ---- Por categoría, producto y medio de pago ----
$byCat = $byProduct = $byMethod = [];
$methodGroups = [
    'tarjeta'  => ['Tarjeta (crédito o débito)', ['tarjeta_credito', 'tarjeta_debito']],
    'cuenta'   => ['Dinero en cuenta MP', ['dinero_cuenta', 'mercadopago']],
    'efectivo' => ['Efectivo', ['efectivo', 'efectivo_cupon']],
    'otros'    => ['Transferencia y otros', ['transferencia', 'otro']],
];
foreach ($rows as $r) {
    $cat = $r['category'] !== '' ? $r['category'] : 'Sin categoría';
    $byCat[$cat] = ($byCat[$cat] ?? 0) + $r['revenue'];

    $key = $r['product_id'] ?? 'x' . $r['product_title'];
    $byProduct[$key] ??= ['title' => $r['product_title'], 'units' => 0, 'revenue' => 0, 'profit' => 0, 'cost_unknown' => false];
    $byProduct[$key]['units'] += (int)$r['quantity'];
    $byProduct[$key]['revenue'] += $r['revenue'];
    $byProduct[$key]['profit'] += $r['profit'];
    $byProduct[$key]['cost_unknown'] = $byProduct[$key]['cost_unknown'] || $r['cost_unknown'];

    foreach ($methodGroups as $g => [, $members]) {
        if (in_array($r['payment_method'], $members, true)) {
            $byMethod[$g] = ($byMethod[$g] ?? 0) + $r['revenue'];
            continue 2;
        }
    }
    $byMethod['otros'] = ($byMethod['otros'] ?? 0) + $r['revenue'];
}
arsort($byCat);
uasort($byProduct, fn($a, $b) => $b['revenue'] <=> $a['revenue']);
$byProduct = array_slice($byProduct, 0, 8, true);

$catData = [];
foreach ($byCat as $name => $v) {
    $catData[] = ['name' => $name, 'value' => $v];
}
$methodData = [];
foreach ($methodGroups as $g => [$label]) {
    if (!empty($byMethod[$g])) {
        $methodData[] = ['key' => $g, 'name' => $label, 'value' => $byMethod[$g]];
    }
}

// ---- Últimos 12 meses (no depende del filtro) ----
$monthStart = $today->modify('first day of this month')->modify('-11 months');
$months = [];
for ($i = 0; $i < 12; $i++) {
    $m = $monthStart->modify("+$i months");
    $months[$m->format('Y-m')] = ['key' => $m->format('Y-m'), 'profit' => 0, 'cost' => 0, 'fees' => 0, 'revenue' => 0];
}
foreach (sales_between($monthStart, $tomorrow) as $r) {
    $k = substr($r['sold_at'], 0, 7);
    if (isset($months[$k])) {
        foreach (['profit', 'cost', 'fees', 'revenue'] as $f) {
            $months[$k][$f] += $r[$f];
        }
    }
}
$monthNames = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
foreach ($months as &$m) {
    $m['label'] = $monthNames[(int)substr($m['key'], 5, 2) - 1];
    $m['long'] = $m['label'] . ' ' . substr($m['key'], 0, 4);
}
unset($m);
$months = array_values($months);
$hasMonthly = array_sum(array_column($months, 'revenue')) > 0;

// ---- Inventario (foto de hoy) ----
$inv = $pdo->query("
    SELECT COALESCE(SUM(stock), 0) AS units,
           COALESCE(SUM(stock * price), 0) AS retail,
           COALESCE(SUM(CASE WHEN cost IS NOT NULL THEN stock * cost END), 0) AS invested,
           COALESCE(SUM(CASE WHEN cost IS NULL AND stock > 0 THEN 1 ELSE 0 END), 0) AS no_cost,
           COALESCE(SUM(CASE WHEN stock <= 0 AND status = 'publicado' THEN 1 ELSE 0 END), 0) AS out_of_stock
    FROM products
")->fetch();

// ---- Comisión real de Mercado Pago (sobre lo cobrado por MP, no sobre ventas en efectivo) ----
$mpPeriod = ['revenue' => 0, 'fees' => 0];
foreach ($rows as $r) {
    if (!$r['manual'] && !$r['fee_unknown']) {
        $mpPeriod['revenue'] += $r['revenue'];
        $mpPeriod['fees'] += $r['fees'];
    }
}
$mpAll = $pdo->query("
    SELECT COALESCE(SUM(total), 0) AS revenue, COALESCE(SUM(total - net_amount), 0) AS fees, COUNT(*) AS n
    FROM orders WHERE status = 'aprobado' AND manual = 0 AND net_amount IS NOT NULL
")->fetch();
$mpRate = $mpAll['revenue'] > 0 ? $mpAll['fees'] / $mpAll['revenue'] : null; // promedio histórico
$calcRate = $mpRate !== null ? round($mpRate * 100, 1) : 7.6;             // valor inicial de la calculadora

// ---- Helpers de vista ----
function pct(?float $v, int $dec = 0): string
{
    return $v === null ? '—' : number_format($v * 100, $dec, ',', '.') . '%';
}
function delta_html(?float $d, string $vs): string
{
    if ($d === null) {
        return '';
    }
    $up = $d >= 0;
    return '<span class="delta ' . ($up ? 'up' : 'down') . '"><span aria-hidden="true">' . ($up ? '▲' : '▼') . '</span> '
        . e(($up ? '+' : '−') . number_format(abs($d) * 100, 0, ',', '.') . '%')
        . ' <span class="vs">' . e($vs) . '</span></span>';
}
$vsLabel = $p === 'mes-pasado' ? 'vs. el mes anterior' : "vs. los $days días anteriores";
$json = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);

admin_header('Resumen', 'resumen');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Tu negocio</p>
    <h1>Resumen</h1>
  </div>
  <a href="/admin/ventas.php?registrar=1" class="btn btn-ghost">+ Registrar venta en el local</a>
</div>

<nav class="chips period" aria-label="Período">
  <?php foreach ($periods as $k => $label): ?>
    <a class="chip" href="?periodo=<?= e($k) ?>" <?= $p === $k ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($now['cost_unknown'] || $now['fee_unknown']): ?>
  <div class="alert alert-warn" role="status">
    <?php if ($now['cost_unknown']): ?>
      <strong><?= $now['cost_unknown'] ?> venta<?= $now['cost_unknown'] > 1 ? 's' : '' ?> sin costo cargado:</strong>
      la ganancia aparece más alta de lo real. Cargá el <em>Costo</em> en cada producto desde
      <a href="/admin/">Publicaciones</a>.
    <?php endif; ?>
    <?php if ($now['fee_unknown']): ?>
      <?= $now['cost_unknown'] ? '<br>' : '' ?><strong><?= $now['fee_unknown'] ?> pago<?= $now['fee_unknown'] > 1 ? 's' : '' ?> de Mercado Pago sin comisión registrada</strong>
      todavía; se completa sola al recargar esta página.
    <?php endif; ?>
  </div>
<?php endif; ?>

<section class="summary" aria-label="Resultado del período">
  <div class="hero-card">
    <p class="stat-l">Ganancia · <?= e(mb_strtolower($periods[$p])) ?></p>
    <p class="hero-n <?= $now['profit'] < 0 ? 'neg' : '' ?>"><?= ($now['profit'] < 0 ? '−' : '') . money(abs($now['profit'])) ?></p>
    <p class="hero-sub">
      <?= $now['margin'] !== null ? 'Margen ' . pct($now['margin']) . ' de lo vendido' : 'Todavía no hay ventas en este período' ?>
      <?= delta_html(delta($prev, $now, 'profit'), $vsLabel) ?>
    </p>
  </div>
  <dl class="ledger" aria-label="Cómo se calcula la ganancia">
    <div><dt>Vendiste</dt><dd><?= money($now['revenue']) ?><?= delta_html(delta($prev, $now, 'revenue'), '') ?></dd></div>
    <div class="minus"><dt>Comisiones y retenciones de Mercado Pago</dt><dd>−<?= money($now['fees']) ?></dd></div>
    <div class="minus"><dt>Costo de la mercadería vendida</dt><dd>−<?= money($now['cost']) ?></dd></div>
    <div class="total"><dt>Ganancia</dt><dd><?= ($now['profit'] < 0 ? '−' : '') . money(abs($now['profit'])) ?></dd></div>
  </dl>
</section>

<section class="stats" aria-label="Indicadores del período">
  <div class="stat"><span class="stat-n"><?= $now['count'] ?></span><span class="stat-l">Ventas</span><?= delta_html(delta($prev, $now, 'count'), '') ?></div>
  <div class="stat"><span class="stat-n"><?= $now['units'] ?></span><span class="stat-l">Unidades vendidas</span></div>
  <div class="stat"><span class="stat-n"><?= money($now['ticket']) ?></span><span class="stat-l">Ticket promedio</span></div>
  <div class="stat">
    <span class="stat-n"><?= $mpPeriod['revenue'] > 0 ? pct($mpPeriod['fees'] / $mpPeriod['revenue'], 1) : '—' ?></span>
    <span class="stat-l">Comisión de Mercado Pago</span>
    <span class="stat-note muted-note">sobre lo cobrado por MP, con IVA y retenciones</span>
  </div>
</section>

<section class="panel calc" aria-labelledby="calcTitle">
  <div class="panel-head">
    <h2 id="calcTitle">¿A cuánto lo vendo?</h2>
    <span class="hint">Calculadora de precio</span>
  </div>
  <div class="calc-grid">
    <form class="calc-form" id="priceCalc" onsubmit="return false">
      <div class="field">
        <label for="c_cost">Lo que te costó ($)</label>
        <input id="c_cost" type="number" min="0" step="1" inputmode="numeric" value="10000">
      </div>
      <div class="field">
        <label for="c_gain">Cuánto querés ganar por unidad ($)</label>
        <input id="c_gain" type="number" min="0" step="1" inputmode="numeric" value="4000">
        <div class="calc-quick" role="group" aria-label="Completar con un porcentaje del costo">
          <span class="hint">Completar con:</span>
          <button type="button" data-pct="20">20%</button>
          <button type="button" data-pct="30">30%</button>
          <button type="button" data-pct="50">50%</button>
          <button type="button" data-pct="100">100%</button>
          <span class="hint">del costo</span>
        </div>
        <p class="hint" id="c_gain_hint"></p>
      </div>
      <div class="field">
        <label for="c_fee">Comisión de Mercado Pago (%)</label>
        <input id="c_fee" type="number" min="0" max="50" step="0.1" inputmode="decimal" value="<?= e(number_format($calcRate, 1, '.', '')) ?>">
        <p class="hint">
          <?php if ($mpRate !== null): ?>
            Tu promedio real hasta hoy: <strong><?= pct($mpRate, 1) ?></strong> (<?= (int)$mpAll['n'] ?> venta<?= $mpAll['n'] > 1 ? 's' : '' ?>).
          <?php else: ?>
            Todavía no hay ventas por Mercado Pago: usamos 7,6% (cobro al instante con IVA) como referencia.
          <?php endif; ?>
        </p>
      </div>
    </form>

    <div class="calc-result" aria-live="polite">
      <p class="stat-l">Precio sugerido</p>
      <p class="calc-price" id="c_price">—</p>
      <dl class="ledger calc-ledger">
        <div><dt>El cliente paga</dt><dd id="c_r_price">—</dd></div>
        <div class="minus"><dt>Mercado Pago se queda con</dt><dd id="c_r_fee">—</dd></div>
        <div class="minus"><dt>Recuperás tu costo</dt><dd id="c_r_cost">—</dd></div>
        <div class="total"><dt>Te queda de ganancia</dt><dd id="c_r_gain">—</dd></div>
      </dl>
      <p class="hint" id="c_note"></p>
    </div>
  </div>

  <details class="calc-help">
    <summary>¿Cómo se calcula y qué más tener en cuenta?</summary>
    <div class="calc-help-body">
      <p><strong>La comisión se cobra sobre el precio final, no sobre el costo.</strong> Por eso no alcanza con
        sumarle el % al costo: si un producto te cuesta $10.000, querés ganar $4.000 y Mercado Pago cobra 7,6%,
        venderlo a $14.000 te deja solo $2.936 (Mercado Pago se lleva $1.064 de esos $14.000).</p>
      <p class="formula">Precio = (Costo + Ganancia) ÷ (1 − Comisión)<br>
        <span>Ejemplo: (10.000 + 4.000) ÷ (1 − 0,076) = <strong>$15.152</strong></span></p>
      <p><strong>Qué incluye la comisión de Mercado Pago:</strong></p>
      <ul>
        <li><strong>Plazo de cobro</strong>: es lo que más la cambia. Al instante cuesta más (≈6,3% + IVA);
          a 10, 18 o 35 días, bastante menos. Lo elegís en tu cuenta de Mercado Pago, en <em>Costos</em>.</li>
        <li><strong>IVA (21%)</strong> sobre la comisión: 6,29% + IVA ≈ 7,6% en total.</li>
        <li><strong>Retenciones de Ingresos Brutos</strong>, según tu provincia y tu situación fiscal.</li>
        <li>Las <strong>cuotas con interés</strong> las paga el comprador. Si ofrecés <em>cuotas sin interés</em>,
          ese costo extra lo pagás vos: subí la comisión en la calculadora.</li>
      </ul>
      <p><strong>Otros costos que conviene sumar al costo del producto:</strong> repuestos, limpieza o pasta
        térmica que le pusiste, embalaje, y tu tiempo de revisión. El envío, si lo pagás vos, también.</p>
    </div>
  </details>
</section>

<div class="viz-grid">
  <section class="panel viz">
    <div class="panel-head"><h2>Ventas por categoría</h2><span class="hint"><?= e($periods[$p]) ?></span></div>
    <?php if ($catData): ?>
      <div class="ranked" id="catChart"></div>
      <script type="application/json" id="catData"><?= $json($catData) ?></script>
    <?php else: ?><p class="muted">Sin ventas en este período.</p><?php endif; ?>
  </section>

  <section class="panel viz">
    <div class="panel-head"><h2>Cómo te pagan</h2><span class="hint"><?= e($periods[$p]) ?></span></div>
    <?php if ($methodData): ?>
      <div class="split" id="methodChart"></div>
      <script type="application/json" id="methodData"><?= $json($methodData) ?></script>
    <?php else: ?><p class="muted">Sin ventas en este período.</p><?php endif; ?>
  </section>
</div>

<section class="panel viz">
  <div class="panel-head"><h2>Lo que más vendiste</h2><span class="hint"><?= e($periods[$p]) ?></span></div>
  <?php if ($byProduct): ?>
    <div class="table-scroll">
      <table class="data">
        <thead><tr><th>Producto</th><th class="num">Unidades</th><th class="num">Vendiste</th><th class="num">Ganancia</th><th class="num">Margen</th></tr></thead>
        <tbody>
          <?php foreach ($byProduct as $bp): ?>
            <tr>
              <td><?= e($bp['title']) ?><?= $bp['cost_unknown'] ? ' <span class="tag-mini" title="Falta cargar el costo">sin costo</span>' : '' ?></td>
              <td class="num"><?= $bp['units'] ?></td>
              <td class="num"><?= money($bp['revenue']) ?></td>
              <td class="num"><?= ($bp['profit'] < 0 ? '−' : '') . money(abs($bp['profit'])) ?></td>
              <td class="num"><?= $bp['revenue'] > 0 ? pct($bp['profit'] / $bp['revenue']) : '—' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?><p class="muted">Sin ventas en este período.</p><?php endif; ?>
</section>

<h2 class="section-title">Panorama general <span class="hint">no depende del período elegido</span></h2>

<section class="panel viz">
  <div class="panel-head">
    <h2>Últimos 12 meses</h2>
    <span class="hint">La altura de cada barra es lo que vendiste en el mes</span>
  </div>
  <?php if ($hasMonthly): ?>
    <ul class="legend" aria-hidden="true">
      <li><i class="sw s1"></i>Ganancia</li>
      <li><i class="sw s2"></i>Costo de mercadería</li>
      <li><i class="sw s3"></i>Comisiones MP</li>
    </ul>
    <div class="columns" id="monthChart" role="img" aria-label="Ventas por mes de los últimos 12 meses, divididas en ganancia, costo y comisiones. La tabla debajo tiene los valores."></div>
    <script type="application/json" id="monthData"><?= $json($months) ?></script>
    <details class="tableview">
      <summary>Ver como tabla</summary>
      <div class="table-scroll">
        <table class="data">
          <thead><tr><th>Mes</th><th class="num">Vendiste</th><th class="num">Comisiones</th><th class="num">Costo</th><th class="num">Ganancia</th></tr></thead>
          <tbody>
            <?php foreach (array_reverse($months) as $m): ?>
              <tr><td><?= e($m['long']) ?></td><td class="num"><?= money($m['revenue']) ?></td><td class="num"><?= money($m['fees']) ?></td>
                <td class="num"><?= money($m['cost']) ?></td><td class="num"><?= ($m['profit'] < 0 ? '−' : '') . money(abs($m['profit'])) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </details>
  <?php else: ?>
    <p class="muted">Cuando tengas ventas, acá vas a ver cómo evolucionan mes a mes.</p>
  <?php endif; ?>
</section>

<section class="stats" aria-label="Inventario">
  <div class="stat"><span class="stat-n"><?= (int)$inv['units'] ?></span><span class="stat-l">Unidades en stock</span></div>
  <div class="stat"><span class="stat-n"><?= money((int)$inv['retail']) ?></span><span class="stat-l">Stock a precio de venta</span></div>
  <div class="stat">
    <span class="stat-n"><?= money((int)$inv['invested']) ?></span><span class="stat-l">Plata invertida en stock</span>
    <?php if ($inv['no_cost']): ?><span class="stat-note"><?= (int)$inv['no_cost'] ?> producto<?= $inv['no_cost'] > 1 ? 's' : '' ?> sin costo</span><?php endif; ?>
  </div>
  <a class="stat stat-link" href="/admin/?estado=sin-stock">
    <span class="stat-n <?= $inv['out_of_stock'] ? 'warn' : '' ?>"><?= (int)$inv['out_of_stock'] ?></span><span class="stat-l">Publicados sin stock →</span>
  </a>
</section>

<div class="tooltip" id="vizTip" role="status" hidden></div>
<script src="/admin/resumen.js?v=4" defer></script>
<?php admin_footer();
