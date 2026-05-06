<?php $pageTitle = 'Dashboard'; include __DIR__ . '/_head.php'; ?>

<div class="flex-1 p-4 md:p-8 overflow-y-auto">

    <!-- Header -->
    <div class="mb-6 md:mb-8 flex items-center justify-between">
        <div>
            <h1 class="font-headline font-extrabold text-slate-900 text-xl md:text-2xl">Dashboard</h1>
            <p class="text-xs md:text-sm text-slate-500 mt-1"><?= date('l, j \d\e F \d\e Y') ?></p>
        </div>
        <div class="text-xs text-slate-400 bg-white border border-slate-200 rounded-lg px-3 py-1.5 hidden sm:block">
            Última actualización: <span id="admin-local-time">--:--</span>
        </div>
        <script>
            var el = document.getElementById('admin-local-time');
            if (el) el.textContent = new Date().toLocaleTimeString('es-ES', {hour:'2-digit', minute:'2-digit'});
        </script>
    </div>

    <!-- KPI Row 1 — Usuarios -->
    <div class="grid grid-cols-2 xl:grid-cols-5 gap-4 mb-4">
        <?php
        $kpis1 = [
            ['icon' => 'group',        'iconColor' => 'text-slate-400',  'fill' => false, 'label' => 'Total usuarios',      'value' => $totalUsers,    'valueColor' => 'text-slate-900',  'sub' => 'registrados en total'],
            ['icon' => 'verified',     'iconColor' => 'text-indigo-500', 'fill' => true,  'label' => 'De pago',             'value' => $payingSubs,    'valueColor' => 'text-indigo-600', 'sub' => 'con suscripción activa de pago'],
            ['icon' => 'diamond',      'iconColor' => 'text-violet-400', 'fill' => true,  'label' => 'VIP / Beta activo',   'value' => $vipUsers + $freeActiveSubs, 'valueColor' => 'text-violet-600', 'sub' => $vipUsers . ' VIP · ' . $freeActiveSubs . ' beta gratuito'],
            ['icon' => 'hourglass_top','iconColor' => 'text-amber-500',  'fill' => true,  'label' => 'En trial',            'value' => $trialUsers,    'valueColor' => 'text-amber-600',  'sub' => 'registrados < 7 días sin sub'],
            ['icon' => 'timer_off',    'iconColor' => 'text-red-400',    'fill' => true,  'label' => 'Trial expirado',      'value' => $expiredTrials, 'valueColor' => 'text-red-600',    'sub' => 'sin convertir'],
        ];
        foreach ($kpis1 as $k):
        ?>
        <div class="bg-white rounded-2xl p-5 border border-slate-100 shadow-sm">
            <div class="flex items-center gap-2 mb-3">
                <span class="material-symbols-outlined <?= $k['iconColor'] ?> text-xl" style="<?= $k['fill'] ? "font-variation-settings:'FILL' 1" : '' ?>"><?= $k['icon'] ?></span>
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider"><?= $k['label'] ?></span>
            </div>
            <div class="font-headline font-black text-3xl <?= $k['valueColor'] ?>"><?= number_format((int)$k['value']) ?></div>
            <p class="text-xs text-slate-400 mt-1.5"><?= $k['sub'] ?></p>
        </div>
        <?php endforeach ?>
    </div>

    <!-- KPI Row 2 — Ingresos -->
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-6 md:mb-8">
        <div class="bg-indigo-600 rounded-2xl p-6 shadow-lg shadow-indigo-500/20">
            <div class="flex items-center gap-2 mb-4">
                <span class="material-symbols-outlined text-indigo-200 text-xl" style="font-variation-settings:'FILL' 1">payments</span>
                <span class="text-xs font-bold text-indigo-200 uppercase tracking-wider">MRR</span>
            </div>
            <div class="font-headline font-black text-4xl text-white"><?= number_format($mrr, 2, ',', '.') ?>€</div>
            <p class="text-xs text-indigo-300 mt-1.5">Ingresos mensuales recurrentes</p>
        </div>

        <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm">
            <div class="flex items-center gap-2 mb-4">
                <span class="material-symbols-outlined text-slate-400 text-xl" style="font-variation-settings:'FILL' 1">trending_up</span>
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">ARR</span>
            </div>
            <div class="font-headline font-black text-4xl text-slate-900"><?= number_format($arr, 2, ',', '.') ?>€</div>
            <p class="text-xs text-slate-400 mt-1.5">Proyección anual (MRR × 12)</p>
        </div>

        <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm">
            <div class="flex items-center gap-2 mb-4">
                <span class="material-symbols-outlined text-emerald-500 text-xl">swap_horiz</span>
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Conversión</span>
            </div>
            <div class="font-headline font-black text-4xl text-emerald-600"><?= $conversionRate ?>%</div>
            <p class="text-xs text-slate-400 mt-1.5">Usuarios → suscriptores activos</p>
        </div>

        <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm">
            <div class="flex items-center gap-2 mb-4">
                <span class="material-symbols-outlined <?= $openMessages > 0 ? 'text-orange-500' : 'text-slate-400' ?> text-xl" style="font-variation-settings:'FILL' 1">forum</span>
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Mensajes abiertos</span>
            </div>
            <div class="font-headline font-black text-4xl <?= $openMessages > 0 ? 'text-orange-600' : 'text-slate-900' ?>"><?= (int)$openMessages ?></div>
            <p class="text-xs mt-1.5">
                <?php if ($openMessages > 0): ?>
                <a href="/admin/messages" class="text-indigo-500 hover:underline font-semibold">Ver mensajes →</a>
                <?php else: ?>
                <span class="text-slate-400">Sin mensajes pendientes</span>
                <?php endif ?>
            </p>
        </div>
    </div>

    <!-- Row 3 — Plans + Status donut -->
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-6 mb-4 md:mb-6">

        <!-- Desglose por plan -->
        <div class="xl:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden min-w-0">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="font-headline font-bold text-slate-900">Suscripciones por plan</h2>
                <span class="text-xs text-slate-400"><?= $payingSubs ?> de pago · <?= $freeActiveSubs ?> gratuitas</span>
            </div>
            <?php if (empty($subsByPlan)): ?>
            <div class="flex flex-col items-center py-12 text-slate-400">
                <span class="material-symbols-outlined text-5xl mb-2 opacity-30">subscriptions</span>
                <p class="text-sm font-medium">No hay suscripciones activas aún</p>
                <p class="text-xs text-slate-300 mt-1">Los datos aparecerán cuando haya usuarios suscritos</p>
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Plan</th>
                            <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Ciclo</th>
                            <th class="text-right px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Precio</th>
                            <th class="text-right px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Usuarios</th>
                            <th class="text-right px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Aportación MRR</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        <?php foreach ($subsByPlan as $plan):
                            $price = (float) $plan['price'];
                            $count = (int)   $plan['cnt'];
                            $isPaying = $price > 0;
                            $contrib = $plan['billing_cycle'] === 'yearly' ? ($price / 12) * $count : $price * $count;
                            $cycleLabel = match($plan['billing_cycle']) {
                                'monthly'  => 'Mensual',
                                'yearly'   => 'Anual',
                                'lifetime' => 'De por vida',
                                default    => $plan['billing_cycle'],
                            };
                        ?>
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-slate-900 capitalize"><?= esc($plan['plan_name']) ?></span>
                                    <?php if ($isPaying): ?>
                                    <span class="text-[10px] font-bold bg-emerald-100 text-emerald-700 px-1.5 py-0.5 rounded-full">pago</span>
                                    <?php else: ?>
                                    <span class="text-[10px] font-bold bg-slate-100 text-slate-500 px-1.5 py-0.5 rounded-full">gratuito</span>
                                    <?php endif ?>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-slate-500"><?= $cycleLabel ?></td>
                            <td class="px-6 py-4 text-right text-slate-700 font-mono"><?= number_format($price, 2, ',', '.') ?>€</td>
                            <td class="px-6 py-4 text-right">
                                <span class="inline-flex items-center justify-center w-8 h-8 rounded-full <?= $isPaying ? 'bg-indigo-50 text-indigo-700' : 'bg-slate-100 text-slate-500' ?> font-black text-sm"><?= $count ?></span>
                            </td>
                            <td class="px-6 py-4 text-right font-bold font-mono <?= $isPaying ? 'text-slate-900' : 'text-slate-400' ?>"><?= number_format($contrib, 2, ',', '.') ?>€</td>
                        </tr>
                        <?php endforeach ?>
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-slate-200 bg-slate-50/50">
                            <td colspan="4" class="px-6 py-4 font-bold text-slate-700">Total MRR</td>
                            <td class="px-6 py-4 text-right font-black text-indigo-700 font-mono text-base"><?= number_format($mrr, 2, ',', '.') ?>€</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php endif ?>
        </div>

        <!-- Donut — distribución de usuarios -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 flex flex-col">
            <h2 class="font-headline font-bold text-slate-900 mb-4">Distribución de usuarios</h2>
            <div class="flex-1 flex items-center justify-center min-h-0">
                <div class="relative w-full" style="max-height:220px">
                    <canvas id="chartStatus"></canvas>
                </div>
            </div>
            <div class="mt-4 space-y-1.5">
                <?php
                $statusDots = [
                    ['color' => 'bg-indigo-500',  'label' => 'De pago',        'value' => $payingSubs],
                    ['color' => 'bg-violet-400',  'label' => 'Beta gratuito',  'value' => $freeActiveSubs],
                    ['color' => 'bg-violet-600',  'label' => 'VIP',            'value' => $vipUsers],
                    ['color' => 'bg-amber-400',   'label' => 'En trial',       'value' => $trialUsers],
                    ['color' => 'bg-red-400',     'label' => 'Trial expirado', 'value' => $expiredTrials],
                ];
                foreach ($statusDots as $dot):
                ?>
                <div class="flex items-center justify-between text-xs">
                    <div class="flex items-center gap-2">
                        <div class="w-2.5 h-2.5 rounded-full <?= $dot['color'] ?>"></div>
                        <span class="text-slate-500"><?= $dot['label'] ?></span>
                    </div>
                    <span class="font-bold text-slate-700"><?= number_format((int)$dot['value']) ?></span>
                </div>
                <?php endforeach ?>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════════════════════ -->
    <!-- SECCIÓN: ACTIVIDAD DE USUARIOS                                         -->
    <!-- ═══════════════════════════════════════════════════════════════════════ -->

    <div class="flex items-center gap-3 mb-4 mt-2">
        <span class="material-symbols-outlined text-indigo-500" style="font-variation-settings:'FILL' 1">monitoring</span>
        <h2 class="font-headline font-extrabold text-slate-800 text-lg">Actividad de usuarios</h2>
        <span class="text-xs text-slate-400 bg-slate-100 rounded-full px-2.5 py-1">Últimos 30 días</span>
    </div>

    <!-- Activity KPIs -->
    <div class="grid grid-cols-2 xl:grid-cols-6 gap-3 md:gap-4 mb-6">
        <?php
        $actKpis = [
            ['icon' => 'person_check', 'fill' => true,  'color' => 'text-indigo-500', 'valColor' => 'text-indigo-700', 'label' => 'Activos hoy',       'value' => $dauToday,               'sub' => 'usuarios únicos (DAU)'],
            ['icon' => 'groups',       'fill' => true,  'color' => 'text-indigo-400', 'valColor' => 'text-indigo-600', 'label' => 'Activos 30 días',    'value' => $mauMonth,               'sub' => 'usuarios únicos (MAU)'],
            ['icon' => 'menu_book',    'fill' => true,  'color' => 'text-emerald-500','valColor' => 'text-emerald-700','label' => 'Sesiones hoy',       'value' => $sessionsToday,          'sub' => 'sesiones de estudio'],
            ['icon' => 'rate_review',  'fill' => true,  'color' => 'text-violet-500', 'valColor' => 'text-violet-700', 'label' => 'Reviews hoy',        'value' => $reviewsToday,           'sub' => 'repasos completados'],
            ['icon' => 'avg_pace',     'fill' => false, 'color' => 'text-cyan-500',   'valColor' => 'text-cyan-700',   'label' => 'Duración media',     'value' => $avgSessionDuration . 'min', 'sub' => 'por sesión (histórico)', 'raw' => true],
            ['icon' => 'schedule',     'fill' => true,  'color' => 'text-amber-500',  'valColor' => 'text-amber-700',  'label' => 'Min estudio / mes',  'value' => number_format((int)$totalStudyMinutesMonth), 'sub' => 'minutos este mes', 'raw' => true],
        ];
        foreach ($actKpis as $k):
        ?>
        <div class="bg-white rounded-2xl p-4 border border-slate-100 shadow-sm">
            <div class="flex items-center gap-2 mb-2">
                <span class="material-symbols-outlined <?= $k['color'] ?> text-lg" style="<?= $k['fill'] ? "font-variation-settings:'FILL' 1" : '' ?>"><?= $k['icon'] ?></span>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider leading-tight"><?= $k['label'] ?></span>
            </div>
            <div class="font-headline font-black text-2xl <?= $k['valColor'] ?>"><?= !empty($k['raw']) ? $k['value'] : number_format((int)$k['value']) ?></div>
            <p class="text-[10px] text-slate-400 mt-1"><?= $k['sub'] ?></p>
        </div>
        <?php endforeach ?>
    </div>

    <!-- Chart 1: DAU + Nuevos usuarios (full width) -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 mb-4">
        <div class="flex items-center justify-between mb-6">
            <div>
                <h3 class="font-headline font-bold text-slate-900">Usuarios activos diarios (DAU)</h3>
                <p class="text-xs text-slate-400 mt-0.5">Usuarios únicos que han usado la app cada día</p>
            </div>
            <div class="flex items-center gap-4 text-xs">
                <div class="flex items-center gap-1.5"><div class="w-3 h-3 rounded-full bg-indigo-500"></div><span class="text-slate-500">DAU</span></div>
                <div class="flex items-center gap-1.5"><div class="w-3 h-3 rounded-full bg-emerald-400"></div><span class="text-slate-500">Nuevos usuarios</span></div>
            </div>
        </div>
        <div style="height:240px"><canvas id="chartDau"></canvas></div>
    </div>

    <!-- Charts Row: Sessions + Reviews/Mocks -->
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-6 mb-4">

        <!-- Sessions + Study time -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h3 class="font-headline font-bold text-slate-900">Sesiones de estudio</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Sesiones diarias y tiempo acumulado</p>
                </div>
                <div class="flex items-center gap-3 text-xs">
                    <div class="flex items-center gap-1.5"><div class="w-3 h-3 rounded-full bg-violet-500"></div><span class="text-slate-500">Sesiones</span></div>
                    <div class="flex items-center gap-1.5"><div class="w-3 h-3 rounded-full bg-cyan-400"></div><span class="text-slate-500">Minutos</span></div>
                </div>
            </div>
            <div style="height:220px"><canvas id="chartSessions"></canvas></div>
        </div>

        <!-- Reviews + Mock exams -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h3 class="font-headline font-bold text-slate-900">Repasos y simulacros</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Actividad de revisión diaria</p>
                </div>
                <div class="flex items-center gap-3 text-xs">
                    <div class="flex items-center gap-1.5"><div class="w-3 h-3 rounded-full bg-amber-400"></div><span class="text-slate-500">Repasos</span></div>
                    <div class="flex items-center gap-1.5"><div class="w-3 h-3 rounded-full bg-rose-400"></div><span class="text-slate-500">Simulacros</span></div>
                </div>
            </div>
            <div style="height:220px"><canvas id="chartReviews"></canvas></div>
        </div>
    </div>

    <!-- Chart: Activity by hour of day -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 mb-4">
        <div class="flex items-center justify-between mb-6">
            <div>
                <h3 class="font-headline font-bold text-slate-900">Actividad por hora del día</h3>
                <p class="text-xs text-slate-400 mt-0.5">Distribución de peticiones según la hora (últimos 30 días)</p>
            </div>
            <div class="flex items-center gap-1.5 text-xs">
                <div class="w-3 h-3 rounded-full bg-indigo-500"></div>
                <span class="text-slate-500">Peticiones</span>
            </div>
        </div>
        <div style="height:200px"><canvas id="chartHours"></canvas></div>
    </div>

    <!-- Crecimiento de usuarios (últimos 30 días) -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 mb-4">
        <div class="flex items-center justify-between mb-6">
            <div>
                <h3 class="font-headline font-bold text-slate-900">Crecimiento de usuarios</h3>
                <p class="text-xs text-slate-400 mt-0.5">Nuevos registros diarios</p>
            </div>
            <div class="flex items-center gap-3">
                <div class="text-right">
                    <div class="text-xs text-slate-400">Esta semana</div>
                    <div class="font-headline font-black text-xl text-emerald-600"><?= number_format((int)$newUsersWeek) ?></div>
                </div>
                <div class="text-right">
                    <div class="text-xs text-slate-400">Este mes</div>
                    <div class="font-headline font-black text-xl text-emerald-500"><?= number_format((int)$newUsersMonth) ?></div>
                </div>
            </div>
        </div>
        <div style="height:180px"><canvas id="chartGrowth"></canvas></div>
    </div>

</div><!-- /flex-1 -->

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function() {
    const labels      = <?= $chartLabels ?>;
    const dau         = <?= $chartDau ?>;
    const newUsers    = <?= $chartNewUsers ?>;
    const sessions    = <?= $chartSessions ?>;
    const minutes     = <?= $chartMinutes ?>;
    const reviews     = <?= $chartReviews ?>;
    const mockExams   = <?= $chartMockExams ?>;
    const hourLabels  = <?= $chartHourLabels ?>;
    const hourData    = <?= $chartHourData ?>;
    const statusLabels = <?= $chartStatusLabels ?>;
    const statusData   = <?= $chartStatusData ?>;

    // Shared options
    const baseFont = { family: 'Inter, system-ui, sans-serif', size: 11 };
    const gridColor = 'rgba(148,163,184,0.12)';
    const tickColor = '#94a3b8';

    function baseScales(yLabel) {
        return {
            x: {
                grid: { color: gridColor },
                ticks: { color: tickColor, font: baseFont, maxTicksLimit: 10 }
            },
            y: {
                grid: { color: gridColor },
                ticks: { color: tickColor, font: baseFont },
                beginAtZero: true,
                title: yLabel ? { display: true, text: yLabel, color: tickColor, font: baseFont } : undefined,
            }
        };
    }

    function baseOptions(opts = {}) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#1e293b',
                    titleColor: '#e2e8f0',
                    bodyColor: '#cbd5e1',
                    padding: 10,
                    cornerRadius: 8,
                    ...opts.tooltip
                }
            },
            ...opts
        };
    }

    // ── DAU chart ─────────────────────────────────────────────────────────────
    new Chart(document.getElementById('chartDau'), {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'DAU',
                    data: dau,
                    borderColor: '#6366f1',
                    backgroundColor: 'rgba(99,102,241,0.08)',
                    borderWidth: 2.5,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    fill: true,
                    tension: 0.35,
                },
                {
                    label: 'Nuevos usuarios',
                    data: newUsers,
                    borderColor: '#34d399',
                    backgroundColor: 'rgba(52,211,153,0.08)',
                    borderWidth: 2,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    fill: true,
                    tension: 0.35,
                    borderDash: [4, 3],
                }
            ]
        },
        options: {
            ...baseOptions(),
            plugins: {
                ...baseOptions().plugins,
                legend: { display: true, position: 'top', align: 'end', labels: { color: '#64748b', font: baseFont, boxWidth: 12, usePointStyle: true } }
            },
            scales: baseScales()
        }
    });

    // ── Sessions + Minutes (dual axis) ────────────────────────────────────────
    new Chart(document.getElementById('chartSessions'), {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'Sesiones',
                    data: sessions,
                    backgroundColor: 'rgba(139,92,246,0.7)',
                    borderRadius: 4,
                    yAxisID: 'y',
                },
                {
                    label: 'Minutos',
                    data: minutes,
                    type: 'line',
                    borderColor: '#22d3ee',
                    backgroundColor: 'rgba(34,211,238,0.08)',
                    borderWidth: 2,
                    pointRadius: 2,
                    pointHoverRadius: 4,
                    fill: true,
                    tension: 0.3,
                    yAxisID: 'y1',
                }
            ]
        },
        options: {
            ...baseOptions(),
            plugins: {
                ...baseOptions().plugins,
                legend: { display: true, position: 'top', align: 'end', labels: { color: '#64748b', font: baseFont, boxWidth: 12, usePointStyle: true } }
            },
            scales: {
                x: {
                    grid: { color: gridColor },
                    ticks: { color: tickColor, font: baseFont, maxTicksLimit: 8 }
                },
                y: {
                    grid: { color: gridColor },
                    ticks: { color: tickColor, font: baseFont },
                    beginAtZero: true,
                    title: { display: true, text: 'Sesiones', color: tickColor, font: baseFont }
                },
                y1: {
                    position: 'right',
                    grid: { drawOnChartArea: false },
                    ticks: { color: '#22d3ee', font: baseFont },
                    beginAtZero: true,
                    title: { display: true, text: 'Minutos', color: '#22d3ee', font: baseFont }
                }
            }
        }
    });

    // ── Reviews + Mock exams ──────────────────────────────────────────────────
    new Chart(document.getElementById('chartReviews'), {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'Repasos',
                    data: reviews,
                    backgroundColor: 'rgba(251,191,36,0.7)',
                    borderRadius: 4,
                },
                {
                    label: 'Simulacros',
                    data: mockExams,
                    backgroundColor: 'rgba(251,113,133,0.7)',
                    borderRadius: 4,
                }
            ]
        },
        options: {
            ...baseOptions(),
            plugins: {
                ...baseOptions().plugins,
                legend: { display: true, position: 'top', align: 'end', labels: { color: '#64748b', font: baseFont, boxWidth: 12, usePointStyle: true } }
            },
            scales: {
                x: {
                    grid: { color: gridColor },
                    ticks: { color: tickColor, font: baseFont, maxTicksLimit: 8 },
                    stacked: false
                },
                y: {
                    grid: { color: gridColor },
                    ticks: { color: tickColor, font: baseFont },
                    beginAtZero: true,
                    stacked: false
                }
            }
        }
    });

    // ── Activity by hour ──────────────────────────────────────────────────────
    const maxHour = Math.max(...hourData);
    const hourBg = hourData.map(v => {
        const alpha = maxHour > 0 ? 0.3 + 0.6 * (v / maxHour) : 0.3;
        return `rgba(99,102,241,${alpha.toFixed(2)})`;
    });

    new Chart(document.getElementById('chartHours'), {
        type: 'bar',
        data: {
            labels: hourLabels,
            datasets: [{
                label: 'Peticiones',
                data: hourData,
                backgroundColor: hourBg,
                borderRadius: 4,
            }]
        },
        options: {
            ...baseOptions(),
            scales: {
                x: {
                    grid: { color: gridColor },
                    ticks: { color: tickColor, font: { ...baseFont, size: 10 } }
                },
                y: {
                    grid: { color: gridColor },
                    ticks: { color: tickColor, font: baseFont },
                    beginAtZero: true,
                }
            }
        }
    });

    // ── Growth ────────────────────────────────────────────────────────────────
    new Chart(document.getElementById('chartGrowth'), {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Nuevos usuarios',
                data: newUsers,
                backgroundColor: 'rgba(52,211,153,0.65)',
                borderColor: '#10b981',
                borderWidth: 1,
                borderRadius: 4,
            }]
        },
        options: {
            ...baseOptions(),
            scales: baseScales('Usuarios')
        }
    });

    // ── Status donut ──────────────────────────────────────────────────────────
    new Chart(document.getElementById('chartStatus'), {
        type: 'doughnut',
        data: {
            labels: statusLabels,
            datasets: [{
                data: statusData,
                backgroundColor: ['#6366f1','#a78bfa','#7c3aed','#fbbf24','#f87171'],
                borderColor: '#fff',
                borderWidth: 3,
                hoverOffset: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#1e293b',
                    titleColor: '#e2e8f0',
                    bodyColor: '#cbd5e1',
                    padding: 10,
                    cornerRadius: 8,
                }
            }
        }
    });
})();
</script>

<?php include __DIR__ . '/_foot.php'; ?>
