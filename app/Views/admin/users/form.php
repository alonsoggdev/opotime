<?php
$isEdit      = $user !== null;
$userId      = $isEdit ? $user['id'] : null;
$actionUrl   = $isEdit ? '/admin/users/' . $userId : '/admin/users';
$old         = $old ?? [];
$trialCutoff = date('Y-m-d H:i:s', strtotime('-7 days'));
$isAdmin     = $isEdit && $user['role_name'] === 'admin';

// Access state for edit
$accessState = null;
if ($isEdit) {
    if ($isAdmin) {
        $accessState = 'admin';
    } elseif ($user['role_name'] === 'vip') {
        $accessState = 'vip';
    } elseif ($subscription) {
        $accessState = 'subscribed';
    } elseif ($user['created_at'] > $trialCutoff) {
        $accessState = 'trial';
    } else {
        $accessState = 'expired';
    }
}
?>
<?= view('admin/_head', ['pageTitle' => $pageTitle, 'activeNav' => $activeNav, 'adminEmail' => $adminEmail, 'openMessages' => $openMessages]) ?>

<header class="flex items-center gap-3 h-14 md:h-16 px-4 md:px-8 bg-white border-b border-slate-200 shrink-0">
    <a href="/admin/users" class="text-slate-400 hover:text-slate-700 transition-colors">
        <span class="material-symbols-outlined">arrow_back</span>
    </a>
    <div>
        <h1 class="text-lg font-bold font-headline text-slate-900"><?= esc($pageTitle) ?></h1>
        <?php if ($isEdit): ?>
        <p class="text-xs text-slate-500 mt-0.5"><?= esc($user['email']) ?> · ID #<?= $userId ?></p>
        <?php endif ?>
    </div>
</header>

<main class="flex-1 p-4 md:p-8 overflow-y-auto">

    <?php if ($errors ?? []): ?>
    <div class="mb-6 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3 space-y-1">
        <?php foreach ($errors as $e): ?>
        <div class="flex items-center gap-2 text-rose-700 text-sm">
            <span class="material-symbols-outlined text-base">error</span><?= esc($e) ?>
        </div>
        <?php endforeach ?>
    </div>
    <?php endif ?>

    <?php if ($success ?? ''): ?>
    <div class="mb-6 flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3 rounded-xl">
        <span class="material-symbols-outlined text-base">check_circle</span><?= esc($success) ?>
    </div>
    <?php endif ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 md:gap-6">

        <!-- Left column: user details + subscription -->
        <div class="lg:col-span-2 space-y-4 md:space-y-6">

            <!-- User details card -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px] text-slate-400">manage_accounts</span>
                    <h2 class="text-sm font-bold text-slate-700">Datos del usuario</h2>
                </div>
                <form id="user-form" action="<?= $actionUrl ?>" method="post" class="p-6 space-y-5">
                    <?= csrf_field() ?>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1.5">Email</label>
                        <input type="email" name="email"
                               value="<?= esc($old['email'] ?? ($user['email'] ?? '')) ?>"
                               required
                               class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-300" />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1.5">
                            Contraseña <?= $isEdit ? '<span class="font-normal text-slate-400">(dejar en blanco para no cambiar)</span>' : '' ?>
                        </label>
                        <input type="password" name="password" autocomplete="new-password"
                               <?= $isEdit ? '' : 'required' ?>
                               class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-300"
                               placeholder="<?= $isEdit ? '••••••••' : 'Mínimo 8 caracteres' ?>" />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1.5">Rol</label>
                        <?php if ($isAdmin): ?>
                        <div class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm bg-slate-50 text-slate-500">Administrador</div>
                        <p class="text-[11px] text-slate-400 mt-1.5">El rol de un administrador no se puede cambiar desde el panel.</p>
                        <?php else: ?>
                        <select name="role" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300">
                            <?php $selectedRole = $old['role'] ?? ($user['role_name'] ?? 'user') ?>
                            <option value="user"  <?= $selectedRole === 'user' ? 'selected' : '' ?>>Usuario</option>
                            <option value="vip"   <?= $selectedRole === 'vip'  ? 'selected' : '' ?>>VIP (acceso gratuito permanente)</option>
                        </select>
                        <p class="text-[11px] text-slate-400 mt-1.5">El rol VIP solo puede asignarse desde el panel de administración.</p>
                        <?php endif ?>
                    </div>

                    <div class="flex items-center justify-between pt-2">
                        <button type="submit"
                                class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold px-5 py-2.5 rounded-xl transition-colors">
                            <span class="material-symbols-outlined text-base">save</span>
                            <?= $isEdit ? 'Guardar cambios' : 'Crear usuario' ?>
                        </button>

                        <?php if ($isEdit && ! $isAdmin): ?>
                        <button type="submit" form="delete-form"
                                onclick="return confirm('¿Eliminar este usuario y todos sus datos? Esta acción no se puede deshacer.')"
                                class="inline-flex items-center gap-1.5 text-xs text-rose-500 hover:text-rose-700 font-semibold transition-colors">
                            <span class="material-symbols-outlined text-base">delete</span>Eliminar usuario
                        </button>
                        <?php endif ?>
                    </div>
                </form>
            </div>

            <?php if ($isEdit): ?>
            <!-- Subscription card -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-[18px] text-slate-400">credit_card</span>
                        <h2 class="text-sm font-bold text-slate-700">Suscripción</h2>
                    </div>
                    <?php
                    $stateBadges = [
                        'subscribed' => ['bg-emerald-100 text-emerald-700', 'Suscrito'],
                        'trial'      => ['bg-amber-100 text-amber-700', 'En trial'],
                        'vip'        => ['bg-violet-100 text-violet-700', 'VIP'],
                        'expired'    => ['bg-rose-100 text-rose-700', 'Expirado'],
                        'admin'      => ['bg-slate-800 text-white', 'Admin · acceso total'],
                    ];
                    [$cls, $lbl] = $stateBadges[$accessState] ?? ['bg-slate-100 text-slate-500', '—'];
                    ?>
                    <span class="text-[11px] font-bold px-2.5 py-1 rounded-full <?= $cls ?>"><?= $lbl ?></span>
                </div>

                <div class="p-6 space-y-5">
                    <?php if ($subscription): ?>
                    <!-- Current active subscription summary -->
                    <div class="flex items-center gap-4 bg-slate-50 rounded-xl p-4 text-sm">
                        <span class="material-symbols-outlined text-emerald-500 text-xl" style="font-variation-settings:'FILL' 1">check_circle</span>
                        <div>
                            <div class="font-semibold text-slate-800"><?= esc(ucfirst($subscription['plan_name'])) ?></div>
                            <div class="text-xs text-slate-500 mt-0.5">
                                Desde <?= date('d/m/Y', strtotime($subscription['start_date'])) ?>
                                <?php if ($subscription['end_date']): ?> · Hasta <?= date('d/m/Y', strtotime($subscription['end_date'])) ?><?php endif ?>
                            </div>
                        </div>
                        <div class="ml-auto">
                            <form action="/admin/users/<?= $userId ?>/subscription/cancel" method="post" onsubmit="return confirm('¿Cancelar la suscripción activa?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="sub_id" value="<?= $subscription['id'] ?>">
                                <button type="submit" class="text-xs text-rose-500 hover:text-rose-700 font-semibold transition-colors">Cancelar</button>
                            </form>
                        </div>
                    </div>
                    <?php endif ?>

                    <!-- Add / edit subscription form -->
                    <form action="/admin/users/<?= $userId ?>/subscription" method="post" class="space-y-4">
                        <?= csrf_field() ?>
                        <?php if ($subscription): ?>
                        <input type="hidden" name="sub_id" value="<?= $subscription['id'] ?>">
                        <?php endif ?>

                        <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wide">
                            <?= $subscription ? 'Modificar suscripción activa' : 'Asignar nueva suscripción' ?>
                        </h3>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1.5">Plan</label>
                                <select name="plan_id" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300">
                                    <option value="">— Selecciona —</option>
                                    <?php foreach ($plans as $plan): ?>
                                    <option value="<?= $plan['id'] ?>" <?= ($subscription && $subscription['plan_id'] == $plan['id']) ? 'selected' : '' ?>>
                                        <?= esc(ucfirst($plan['name'])) ?> (<?= $plan['billing_cycle'] ?>)
                                        <?php if ($plan['price'] > 0): ?> — €<?= number_format((float) $plan['price'], 2) ?><?php endif ?>
                                    </option>
                                    <?php endforeach ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1.5">Estado</label>
                                <select name="sub_status" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300">
                                    <option value="active"    <?= ($subscription && $subscription['status'] === 'active')    ? 'selected' : '' ?>>Activo</option>
                                    <option value="cancelled" <?= ($subscription && $subscription['status'] === 'cancelled') ? 'selected' : '' ?>>Cancelado</option>
                                    <option value="expired"   <?= ($subscription && $subscription['status'] === 'expired')   ? 'selected' : '' ?>>Expirado</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1.5">Fecha inicio</label>
                                <input type="date" name="start_date"
                                       value="<?= $subscription ? date('Y-m-d', strtotime($subscription['start_date'])) : date('Y-m-d') ?>"
                                       required
                                       class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-300" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 mb-1.5">Fecha fin <span class="font-normal text-slate-400">(vacío = sin límite)</span></label>
                                <input type="date" name="end_date"
                                       value="<?= ($subscription && $subscription['end_date']) ? date('Y-m-d', strtotime($subscription['end_date'])) : '' ?>"
                                       class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-300" />
                            </div>
                        </div>

                        <button type="submit"
                                class="inline-flex items-center gap-2 bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold px-4 py-2 rounded-xl transition-colors">
                            <span class="material-symbols-outlined text-base">save</span>
                            <?= $subscription ? 'Actualizar suscripción' : 'Asignar suscripción' ?>
                        </button>
                    </form>

                    <!-- Subscription history -->
                    <?php if (count($subHistory) > 1 || (count($subHistory) === 1 && $subHistory[0]['status'] !== 'active')): ?>
                    <div class="pt-4 border-t border-slate-100">
                        <h3 class="text-xs font-semibold text-slate-400 uppercase tracking-wide mb-3">Historial</h3>
                        <div class="space-y-2">
                            <?php foreach ($subHistory as $sh): ?>
                            <?php if ($subscription && $sh['id'] == $subscription['id']) continue; ?>
                            <div class="flex items-center justify-between text-xs text-slate-500">
                                <span><?= esc(ucfirst($sh['plan_name'])) ?></span>
                                <span><?= date('d/m/Y', strtotime($sh['start_date'])) ?><?= $sh['end_date'] ? ' → ' . date('d/m/Y', strtotime($sh['end_date'])) : ' → ∞' ?></span>
                                <span class="<?= $sh['status'] === 'active' ? 'text-emerald-600' : 'text-slate-400' ?> font-medium"><?= esc($sh['status']) ?></span>
                            </div>
                            <?php endforeach ?>
                        </div>
                    </div>
                    <?php endif ?>
                </div>
            </div>
            <?php endif ?>

        </div>

        <!-- Right column: stats + meta -->
        <div class="space-y-6">

            <?php if ($isEdit && $activityStats): ?>
            <!-- Activity stats -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px] text-slate-400">bar_chart</span>
                    <h2 class="text-sm font-bold text-slate-700">Actividad</h2>
                </div>
                <div class="p-5 space-y-3">
                    <?php
                    $actRows = [
                        ['icon' => 'topic',        'label' => 'Temas seguidos',    'value' => $activityStats['topic_count']],
                        ['icon' => 'timer',        'label' => 'Sesiones estudio', 'value' => $activityStats['session_count']],
                        ['icon' => 'quiz',         'label' => 'Simulacros',       'value' => $activityStats['mock_count']],
                        ['icon' => 'repeat',       'label' => 'Repasos SM-2',     'value' => $activityStats['review_count']],
                    ];
                    foreach ($actRows as $row):
                    ?>
                    <div class="flex items-center justify-between text-sm">
                        <div class="flex items-center gap-2 text-slate-500">
                            <span class="material-symbols-outlined text-[16px]"><?= $row['icon'] ?></span>
                            <?= $row['label'] ?>
                        </div>
                        <span class="font-semibold text-slate-800"><?= number_format((int) $row['value']) ?></span>
                    </div>
                    <?php endforeach ?>
                </div>
            </div>

            <!-- Account meta -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px] text-slate-400">info</span>
                    <h2 class="text-sm font-bold text-slate-700">Cuenta</h2>
                </div>

                <!-- VIP toggle -->
                <?php $isVip = ($user['role_name'] === 'vip') ?>
                <?php if (! $isAdmin): ?>
                <div class="px-5 pt-5">
                    <div class="rounded-xl border-2 <?= $isVip ? 'border-violet-300 bg-violet-50' : 'border-dashed border-slate-200 bg-slate-50' ?> p-4 flex items-center justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <span class="material-symbols-outlined text-2xl <?= $isVip ? 'text-violet-500' : 'text-slate-300' ?>"
                                  style="font-variation-settings:'FILL' <?= $isVip ? '1' : '0' ?>">diamond</span>
                            <div>
                                <div class="text-sm font-bold <?= $isVip ? 'text-violet-700' : 'text-slate-500' ?>">
                                    <?= $isVip ? 'Usuario VIP' : 'Sin VIP' ?>
                                </div>
                                <div class="text-[11px] <?= $isVip ? 'text-violet-500' : 'text-slate-400' ?>">
                                    <?= $isVip ? 'Acceso gratuito permanente' : 'Sin acceso especial' ?>
                                </div>
                            </div>
                        </div>
                        <form action="/admin/users/<?= $userId ?>/toggle-vip" method="post">
                            <?= csrf_field() ?>
                            <button type="submit"
                                    class="text-xs font-bold px-3 py-1.5 rounded-lg transition-colors <?= $isVip ? 'bg-violet-100 hover:bg-violet-200 text-violet-700' : 'bg-indigo-600 hover:bg-indigo-700 text-white' ?>">
                                <?= $isVip ? 'Quitar VIP' : 'Hacer VIP' ?>
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif ?>

                <div class="p-5 space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-slate-500">Registro</span>
                        <span class="font-medium text-slate-700"><?= date('d/m/Y H:i', strtotime($user['created_at'])) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Trial hasta</span>
                        <span class="font-medium text-slate-700"><?= date('d/m/Y', strtotime($user['created_at'] . ' +7 days')) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Proveedor</span>
                        <span class="font-medium text-slate-700 capitalize"><?= esc($user['provider'] ?? 'email') ?></span>
                    </div>
                    <?php if ($activityStats['last_seen_at']): ?>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Último acceso</span>
                        <span class="font-medium text-slate-700"><?= date('d/m/Y', strtotime($activityStats['last_seen_at'])) ?></span>
                    </div>
                    <?php endif ?>
                    <?php
                    $firstSub = null;
                    if ($subHistory) {
                        $firsts = array_filter(array_column($subHistory, 'start_date'));
                        if ($firsts) $firstSub = min($firsts);
                    }
                    ?>
                    <?php if ($firstSub): ?>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Conversión</span>
                        <span class="font-medium text-emerald-600"><?= date('d/m/Y', strtotime($firstSub)) ?></span>
                    </div>
                    <?php endif ?>
                </div>
            </div>
            <?php endif ?>

            <?php if (! $isEdit): ?>
            <!-- Subscription for new user -->
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px] text-slate-400">credit_card</span>
                    <h2 class="text-sm font-bold text-slate-700">Suscripción inicial <span class="font-normal text-slate-400">(opcional)</span></h2>
                </div>
                <p class="px-5 pt-4 text-xs text-slate-400">Completa el formulario de usuario y pulsa "Crear usuario". Los campos de suscripción se incluyen en ese envío.</p>
                <div class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1.5">Plan</label>
                        <select name="plan_id" form="user-form" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300">
                            <option value="">Sin suscripción</option>
                            <?php foreach ($plans as $plan): ?>
                            <option value="<?= $plan['id'] ?>">
                                <?= esc(ucfirst($plan['name'])) ?> (<?= $plan['billing_cycle'] ?>)
                                <?php if ($plan['price'] > 0): ?> — €<?= number_format((float) $plan['price'], 2) ?><?php endif ?>
                            </option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1.5">Fecha inicio</label>
                        <input type="date" name="start_date" form="user-form" value="<?= date('Y-m-d') ?>"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-300" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1.5">Fecha fin <span class="font-normal text-slate-400">(vacío = sin límite)</span></label>
                        <input type="date" name="end_date" form="user-form"
                               class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-300" />
                    </div>
                </div>
            </div>
            <?php endif ?>

        </div>
    </div>
</main>

<?php if ($isEdit && ! $isAdmin): ?>
<form id="delete-form" action="/admin/users/<?= $userId ?>/delete" method="post" class="hidden">
    <?= csrf_field() ?>
</form>
<?php endif ?>

<?= view('admin/_foot') ?>
