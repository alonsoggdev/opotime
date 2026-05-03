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
        <!-- MRR destacado -->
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

    <!-- Row 3 — Plans + New users -->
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

        <!-- Nuevos usuarios -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <h2 class="font-headline font-bold text-slate-900 mb-6">Crecimiento</h2>
            <div class="space-y-7">
                <?php
                $growthItems = [
                    ['label' => 'Esta semana', 'value' => $newUsersWeek,  'color' => 'bg-indigo-500'],
                    ['label' => 'Este mes',    'value' => $newUsersMonth, 'color' => 'bg-indigo-300'],
                ];
                foreach ($growthItems as $g):
                    $pct = $totalUsers > 0 ? min(100, round(($g['value'] / $totalUsers) * 100)) : 0;
                ?>
                <div>
                    <div class="flex justify-between items-baseline mb-2">
                        <span class="text-sm text-slate-500"><?= $g['label'] ?></span>
                        <span class="font-headline font-black text-3xl text-slate-900"><?= number_format((int)$g['value']) ?></span>
                    </div>
                    <div class="h-1.5 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full <?= $g['color'] ?> rounded-full transition-all duration-700" style="width:<?= $pct ?>%"></div>
                    </div>
                    <p class="text-xs text-slate-400 mt-1"><?= $pct ?>% del total de usuarios</p>
                </div>
                <?php endforeach ?>
                <div class="pt-4 border-t border-slate-100 space-y-2">
                    <?php
                    $totals = [
                        ['label' => 'Total registrados', 'value' => $totalUsers,                           'color' => 'font-bold text-slate-900'],
                        ['label' => 'De pago',           'value' => $payingSubs,                           'color' => 'text-indigo-600 font-semibold'],
                        ['label' => 'VIP / Beta gratis', 'value' => $vipUsers + $freeActiveSubs,           'color' => 'text-violet-600 font-semibold'],
                        ['label' => 'En trial',          'value' => $trialUsers,                           'color' => 'text-amber-600'],
                        ['label' => 'Sin acceso',        'value' => $expiredTrials,                        'color' => 'text-red-500'],
                    ];
                    foreach ($totals as $t):
                    ?>
                    <div class="flex justify-between text-sm">
                        <span class="text-slate-500"><?= $t['label'] ?></span>
                        <span class="<?= $t['color'] ?>"><?= number_format((int)$t['value']) ?></span>
                    </div>
                    <?php endforeach ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Usuarios recientes -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden min-w-0">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h2 class="font-headline font-bold text-slate-900">Usuarios recientes</h2>
            <span class="text-xs text-slate-400">Últimos 15 registros</span>
        </div>
        <?php if (empty($recentUsers)): ?>
        <div class="flex flex-col items-center py-14 text-slate-400">
            <span class="material-symbols-outlined text-5xl mb-2 opacity-30">group</span>
            <p class="text-sm font-medium">Aún no hay usuarios registrados</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-100">
                        <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Email</th>
                        <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Estado</th>
                        <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Plan</th>
                        <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Registro</th>
                        <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Trial expira</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    <?php foreach ($recentUsers as $user):
                        $regDate  = new DateTime($user['created_at']);
                        $trialEnd = (clone $regDate)->modify('+7 days');
                        $now      = new DateTime();
                        $isVip    = $user['role_name'] === 'vip';
                        $isBeta   = $user['sub_status'] === 'active' && (float)($user['plan_price'] ?? 0) == 0;
                        $isPaying = $user['sub_status'] === 'active' && (float)($user['plan_price'] ?? 0) > 0;

                        if ($isVip) {
                            $badge = ['bg-violet-50 text-violet-700', 'VIP'];
                        } elseif ($isPaying) {
                            $badge = ['bg-indigo-50 text-indigo-700', 'Suscrito'];
                        } elseif ($isBeta) {
                            $badge = ['bg-slate-100 text-slate-600', 'Beta'];
                        } elseif ($now < $trialEnd) {
                            $daysLeft = (int) $now->diff($trialEnd)->days;
                            $badge = ['bg-amber-50 text-amber-700', "Trial · {$daysLeft}d"];
                        } else {
                            $badge = ['bg-red-50 text-red-600', 'Expirado'];
                        }
                    ?>
                    <tr class="hover:bg-slate-50/70 transition-colors">
                        <td class="px-6 py-3.5">
                            <div class="flex items-center gap-2">
                                <?php if ($isVip): ?>
                                <span class="material-symbols-outlined text-violet-400 text-base shrink-0" style="font-variation-settings:'FILL' 1">diamond</span>
                                <?php endif ?>
                                <span class="font-medium text-slate-900"><?= esc($user['email']) ?></span>
                            </div>
                        </td>
                        <td class="px-6 py-3.5">
                            <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-bold <?= $badge[0] ?>"><?= $badge[1] ?></span>
                        </td>
                        <td class="px-6 py-3.5 text-slate-500 capitalize"><?= $user['plan_name'] ? esc($user['plan_name']) : '—' ?></td>
                        <td class="px-6 py-3.5 text-slate-500 font-mono text-xs"><?= $regDate->format('d/m/Y H:i') ?></td>
                        <td class="px-6 py-3.5 text-slate-500 font-mono text-xs"><?= $trialEnd->format('d/m/Y') ?></td>
                        <td class="px-6 py-3.5 text-right">
                            <a href="/admin/users/<?= $user['id'] ?>/edit" class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 hover:text-indigo-800 transition-colors">
                                <span class="material-symbols-outlined text-[15px]">edit</span>Editar
                            </a>
                        </td>
                    </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <?php endif ?>
    </div>

</div><!-- /flex-1 -->

<?php include __DIR__ . '/_foot.php'; ?>
