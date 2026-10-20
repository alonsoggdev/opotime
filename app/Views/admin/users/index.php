<?= view('admin/_head', ['pageTitle' => $pageTitle, 'activeNav' => $activeNav, 'adminEmail' => $adminEmail, 'openMessages' => $openMessages]) ?>

<header class="flex items-center justify-between h-14 md:h-16 px-4 md:px-8 bg-white border-b border-slate-200 shrink-0">
    <div>
        <h1 class="text-base md:text-lg font-bold font-headline text-slate-900">Usuarios</h1>
        <p class="text-xs text-slate-500 mt-0.5 hidden sm:block">Gestión de cuentas y suscripciones</p>
    </div>
    <a href="/admin/users/create" class="inline-flex items-center gap-1.5 md:gap-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs md:text-sm font-semibold px-3 md:px-4 py-2 rounded-xl transition-colors">
        <span class="material-symbols-outlined text-base">person_add</span>
        <span class="hidden sm:inline">Nuevo usuario</span>
        <span class="sm:hidden">Nuevo</span>
    </a>
</header>

<main class="flex-1 p-4 md:p-8 space-y-4 md:space-y-6 overflow-y-auto">

    <?php if ($flash = session()->getFlashdata('success')): ?>
    <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3 rounded-xl">
        <span class="material-symbols-outlined text-base">check_circle</span>
        <?= esc($flash) ?>
    </div>
    <?php endif ?>

    <!-- Stats bar -->
    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3 md:gap-4">
        <?php
        $statItems = [
            ['label' => 'Total',      'value' => $stats['total'] ?? 0,           'color' => 'slate',  'filter' => ''],
            ['label' => 'En trial',   'value' => $stats['trial_count'] ?? 0,     'color' => 'amber',  'filter' => 'trial'],
            ['label' => 'Suscritos',  'value' => $stats['subscribed_count'] ?? 0,'color' => 'emerald','filter' => 'subscribed'],
            ['label' => 'VIP',        'value' => $stats['vip_count'] ?? 0,       'color' => 'violet', 'filter' => 'vip'],
            ['label' => 'Expirados',  'value' => $stats['expired_count'] ?? 0,   'color' => 'rose',   'filter' => 'expired'],
        ];
        $colorMap = [
            'slate'   => ['card' => 'bg-white border-slate-200',   'val' => 'text-slate-900', 'lbl' => 'text-slate-500'],
            'amber'   => ['card' => 'bg-amber-50 border-amber-200', 'val' => 'text-amber-700', 'lbl' => 'text-amber-600'],
            'emerald' => ['card' => 'bg-emerald-50 border-emerald-200', 'val' => 'text-emerald-700', 'lbl' => 'text-emerald-600'],
            'violet'  => ['card' => 'bg-violet-50 border-violet-200', 'val' => 'text-violet-700', 'lbl' => 'text-violet-600'],
            'rose'    => ['card' => 'bg-rose-50 border-rose-200',   'val' => 'text-rose-700',  'lbl' => 'text-rose-600'],
        ];
        foreach ($statItems as $s):
            $active = ($statusFilter === $s['filter'] && $s['filter'] !== '') || ($statusFilter === '' && $s['filter'] === '');
            $c = $colorMap[$s['color']];
            $href = '/admin/users?' . http_build_query(array_filter(['q' => $search, 'role' => $roleFilter, 'status' => $s['filter']]));
        ?>
        <a href="<?= $href ?>"
           class="rounded-2xl border p-4 flex flex-col gap-1 transition-all <?= $c['card'] ?> <?= $active ? 'ring-2 ring-indigo-400 ring-offset-1' : 'hover:shadow-sm' ?>">
            <span class="text-2xl font-bold font-headline <?= $c['val'] ?>"><?= number_format((int) $s['value']) ?></span>
            <span class="text-xs font-medium <?= $c['lbl'] ?>"><?= $s['label'] ?></span>
        </a>
        <?php endforeach ?>
    </div>

    <!-- Filters -->
    <form method="get" action="/admin/users" class="flex flex-wrap gap-2 md:gap-3 items-center">
        <div class="relative w-full sm:flex-1 sm:max-w-sm">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">search</span>
            <input type="text" name="q" value="<?= esc($search) ?>" placeholder="Buscar por email…"
                   class="w-full pl-9 pr-4 py-2 text-sm border border-slate-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300" />
        </div>
        <select name="role" class="text-sm border border-slate-200 rounded-xl px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300">
            <option value="">Todos los roles</option>
            <option value="user" <?= $roleFilter === 'user' ? 'selected' : '' ?>>Usuario</option>
            <option value="vip"  <?= $roleFilter === 'vip'  ? 'selected' : '' ?>>VIP</option>
            <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
        </select>
        <select name="status" class="text-sm border border-slate-200 rounded-xl px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300">
            <option value="">Todos los estados</option>
            <option value="trial"      <?= $statusFilter === 'trial'      ? 'selected' : '' ?>>En trial</option>
            <option value="subscribed" <?= $statusFilter === 'subscribed' ? 'selected' : '' ?>>Suscrito</option>
            <option value="vip"        <?= $statusFilter === 'vip'        ? 'selected' : '' ?>>VIP</option>
            <option value="expired"    <?= $statusFilter === 'expired'    ? 'selected' : '' ?>>Expirado</option>
        </select>
        <button type="submit" class="text-sm font-semibold bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-xl transition-colors">Filtrar</button>
        <?php if ($search || $roleFilter || $statusFilter): ?>
        <a href="/admin/users" class="text-sm text-slate-500 hover:text-slate-800 transition-colors px-2">Limpiar</a>
        <?php endif ?>
    </form>

    <!-- Table -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden min-w-0">
        <?php if (empty($users)): ?>
        <div class="py-16 text-center text-slate-400 text-sm">No se encontraron usuarios.</div>
        <?php else: ?>
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-slate-100 text-xs font-semibold text-slate-400 uppercase tracking-wide">
                    <th class="px-4 md:px-5 py-3 text-left">Usuario</th>
                    <th class="px-4 md:px-5 py-3 text-left hidden sm:table-cell">Rol</th>
                    <th class="px-4 md:px-5 py-3 text-left">Estado</th>
                    <th class="px-4 md:px-5 py-3 text-left hidden md:table-cell">Plan</th>
                    <th class="px-4 md:px-5 py-3 text-left hidden lg:table-cell">Registro</th>
                    <th class="px-4 md:px-5 py-3 text-left hidden lg:table-cell">Conversión</th>
                    <th class="px-4 md:px-5 py-3 text-right"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($users as $u): ?>
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="px-4 md:px-5 py-3.5">
                        <div class="flex items-center gap-2 md:gap-3">
                            <div class="w-7 h-7 md:w-8 md:h-8 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center text-xs font-bold shrink-0">
                                <?= strtoupper(substr($u['email'], 0, 1)) ?>
                            </div>
                            <div class="min-w-0">
                                <div class="font-medium text-slate-800 truncate max-w-[130px] sm:max-w-[180px] md:max-w-[220px] text-xs md:text-sm"><?= esc($u['email']) ?></div>
                                <?php if ($u['provider'] === 'google'): ?>
                                <span class="text-[10px] text-slate-400 font-medium">via Google</span>
                                <?php endif ?>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 md:px-5 py-3.5 hidden sm:table-cell">
                        <?php if ($u['role_name'] === 'admin'): ?>
                        <span class="inline-flex items-center gap-1 bg-slate-800 text-white text-[11px] font-bold px-2 py-0.5 rounded-full">
                            <span class="material-symbols-outlined text-[12px]" style="font-variation-settings:'FILL' 1">shield_person</span>Admin
                        </span>
                        <?php elseif ($u['role_name'] === 'vip'): ?>
                        <span class="inline-flex items-center gap-1 bg-violet-100 text-violet-700 text-[11px] font-bold px-2 py-0.5 rounded-full">
                            <span class="material-symbols-outlined text-[12px]" style="font-variation-settings:'FILL' 1">diamond</span>VIP
                        </span>
                        <?php else: ?>
                        <span class="text-xs text-slate-500">Usuario</span>
                        <?php endif ?>
                    </td>
                    <td class="px-4 md:px-5 py-3.5">
                        <?php
                        $stateBadges = [
                            'subscribed' => ['bg-emerald-100 text-emerald-700', 'Suscrito'],
                            'trial'      => ['bg-amber-100 text-amber-700', 'Trial'],
                            'vip'        => ['bg-violet-100 text-violet-700', 'VIP'],
                            'admin'      => ['bg-slate-800 text-white', 'Acceso total'],
                            'expired'    => ['bg-rose-100 text-rose-700', 'Expirado'],
                        ];
                        [$cls, $lbl] = $stateBadges[$u['access_state']] ?? ['bg-slate-100 text-slate-500', '—'];
                        ?>
                        <span class="inline-block text-[11px] font-bold px-2 py-0.5 rounded-full <?= $cls ?>"><?= $lbl ?></span>
                        <?php if ($u['access_state'] === 'trial'): ?>
                        <div class="text-[10px] text-amber-600 mt-0.5">hasta <?= date('d/m', strtotime($u['trial_ends_at'])) ?></div>
                        <?php endif ?>
                    </td>
                    <td class="px-4 md:px-5 py-3.5 text-slate-600 text-xs hidden md:table-cell">
                        <?= $u['plan_name'] ? esc(ucfirst($u['plan_name'])) : '<span class="text-slate-300">—</span>' ?>
                    </td>
                    <td class="px-4 md:px-5 py-3.5 text-slate-500 text-xs whitespace-nowrap hidden lg:table-cell">
                        <?= date('d/m/Y', strtotime($u['created_at'])) ?>
                    </td>
                    <td class="px-4 md:px-5 py-3.5 text-slate-500 text-xs whitespace-nowrap hidden lg:table-cell">
                        <?= $u['first_sub_date'] ? date('d/m/Y', strtotime($u['first_sub_date'])) : '<span class="text-slate-300">—</span>' ?>
                    </td>
                    <td class="px-4 md:px-5 py-3.5 text-right">
                        <a href="/admin/users/<?= $u['id'] ?>/edit"
                           class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 hover:text-indigo-800 transition-colors">
                            <span class="material-symbols-outlined text-[15px]">edit</span>
                            <span class="hidden sm:inline">Editar</span>
                        </a>
                    </td>
                </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        </div><!-- /overflow-x-auto -->

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="border-t border-slate-100 px-5 py-3 flex items-center justify-between text-xs text-slate-500">
            <span>Mostrando <?= number_format(($page - 1) * $perPage + 1) ?>–<?= number_format(min($page * $perPage, $total)) ?> de <?= number_format($total) ?></span>
            <div class="flex gap-1">
                <?php for ($p = max(1, $page - 3); $p <= min($totalPages, $page + 3); $p++): ?>
                <a href="/admin/users?<?= http_build_query(array_filter(['q' => $search, 'role' => $roleFilter, 'status' => $statusFilter, 'page' => $p])) ?>"
                   class="px-2.5 py-1 rounded-lg font-semibold transition-colors <?= $p === $page ? 'bg-indigo-600 text-white' : 'hover:bg-slate-100 text-slate-600' ?>">
                    <?= $p ?>
                </a>
                <?php endfor ?>
            </div>
        </div>
        <?php endif ?>
        <?php endif ?>
    </div>
</main>

<?= view('admin/_foot') ?>
