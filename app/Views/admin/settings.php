<?php $pageTitle = 'Configuración'; include __DIR__ . '/_head.php'; ?>

<div class="flex-1 p-8 overflow-y-auto max-w-4xl">

    <div class="mb-8">
        <h1 class="font-headline font-extrabold text-slate-900 text-2xl">Configuración</h1>
        <p class="text-sm text-slate-500 mt-1">Gestiona la fase beta, precios y parámetros globales de la app.</p>
    </div>

    <?php if ($saved): ?>
    <div class="mb-6 flex items-center gap-2 bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl text-sm font-semibold">
        <span class="material-symbols-outlined text-base" style="font-variation-settings:'FILL' 1">check_circle</span>
        Configuración guardada correctamente.
    </div>
    <?php endif ?>

    <form method="POST" action="/admin/settings" class="space-y-8">

        <!-- Beta phase -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="material-symbols-outlined text-xl <?= $betaActive ? 'text-amber-500' : 'text-slate-400' ?>" style="font-variation-settings:'FILL' 1">rocket_launch</span>
                    <h2 class="font-headline font-bold text-slate-900">Fase Beta</h2>
                </div>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold <?= $betaActive ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-500' ?>">
                    <span class="w-1.5 h-1.5 rounded-full <?= $betaActive ? 'bg-amber-500' : 'bg-slate-400' ?>"></span>
                    <?= $betaActive ? 'Activa hasta el ' . date('d/m/Y', strtotime($betaEnd)) : 'Terminada el ' . date('d/m/Y', strtotime($betaEnd)) ?>
                </span>
            </div>
            <div class="p-6 space-y-6">

                <div class="grid sm:grid-cols-2 gap-6">
                    <div class="space-y-1.5">
                        <label class="block text-sm font-semibold text-slate-700">Fecha de fin de la beta</label>
                        <p class="text-xs text-slate-400">Los nuevos usuarios recibirán acceso beta gratuito hasta esta fecha. Después, ya no se asignará acceso beta a los registros nuevos.</p>
                        <input
                            type="date"
                            name="beta_end_date"
                            value="<?= esc($betaEnd) ?>"
                            class="mt-2 w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900 focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400 transition-colors"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label class="block text-sm font-semibold text-slate-700">Precio especial beta alumni (€/mes)</label>
                        <p class="text-xs text-slate-400">Precio exclusivo que se ofrecerá a los usuarios que tuvieron acceso beta cuando esta expire. Actualiza también el plan <code class="bg-slate-100 px-1 rounded text-xs">beta_alumni</code>.</p>
                        <div class="mt-2 relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 font-semibold text-sm">€</span>
                            <input
                                type="number"
                                name="beta_alumni_price"
                                value="<?= esc($settings['beta_alumni_price'] ?? '3.99') ?>"
                                step="0.01"
                                min="0"
                                class="w-full border border-slate-200 rounded-xl pl-8 pr-4 py-2.5 text-sm text-slate-900 focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400 transition-colors"
                            />
                        </div>
                    </div>
                </div>

                <!-- Beta info box -->
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800 space-y-1">
                    <p class="font-semibold flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">info</span>
                        ¿Cómo funciona la fase beta?
                    </p>
                    <ul class="list-disc list-inside space-y-1 text-amber-700 text-xs ml-6">
                        <li>Mientras la beta esté activa, cada nuevo usuario registrado recibe automáticamente una suscripción beta gratuita con fecha de vencimiento igual a la fecha de fin.</li>
                        <li>Cuando la beta termina, los usuarios beta pierden acceso y se les muestra la pantalla de suscripción con el precio especial alumni.</li>
                        <li>Los usuarios nuevos registrados después de la beta siguen el flujo normal (trial de 7 días).</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Subscription plans -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <span class="material-symbols-outlined text-xl text-indigo-500" style="font-variation-settings:'FILL' 1">payments</span>
                <h2 class="font-headline font-bold text-slate-900">Planes de suscripción</h2>
            </div>
            <div class="p-6">
                <p class="text-xs text-slate-400 mb-5">Los cambios de precio afectan a nuevas suscripciones. Las suscripciones existentes mantienen el precio de cuando se crearon.</p>
                <div class="space-y-3">
                    <?php foreach ($plans as $plan):
                        $cycleLabel = match($plan['billing_cycle']) {
                            'monthly'  => 'Mensual',
                            'yearly'   => 'Anual',
                            'lifetime' => 'De por vida',
                            default    => $plan['billing_cycle'],
                        };
                        $isReadonly = $plan['name'] === 'beta'; // beta siempre 0€
                        $planLabels = [
                            'beta'         => ['label' => 'Beta (acceso gratuito durante la fase beta)', 'color' => 'bg-amber-50 text-amber-700'],
                            'beta_alumni'  => ['label' => 'Beta Alumni (precio especial post-beta)', 'color' => 'bg-orange-50 text-orange-700'],
                            'monthly'      => ['label' => 'Plan mensual', 'color' => 'bg-indigo-50 text-indigo-700'],
                            'yearly'       => ['label' => 'Plan anual', 'color' => 'bg-emerald-50 text-emerald-700'],
                        ];
                        $info = $planLabels[$plan['name']] ?? ['label' => ucfirst($plan['name']), 'color' => 'bg-slate-100 text-slate-600'];
                    ?>
                    <div class="flex items-center gap-4 p-4 rounded-xl border border-slate-100 bg-slate-50/50">
                        <div class="flex-1">
                            <div class="flex items-center gap-2 mb-0.5">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-bold <?= $info['color'] ?>"><?= $info['label'] ?></span>
                                <span class="text-xs text-slate-400"><?= $cycleLabel ?></span>
                            </div>
                            <p class="text-xs text-slate-500 font-mono"><?= esc($plan['name']) ?></p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="text-slate-400 font-semibold text-sm">€</span>
                            <input
                                type="number"
                                name="plan_price[<?= (int)$plan['id'] ?>]"
                                value="<?= esc($plan['price']) ?>"
                                step="0.01"
                                min="0"
                                <?= $isReadonly ? 'readonly' : '' ?>
                                class="w-28 border border-slate-200 rounded-xl px-3 py-2 text-sm text-right font-mono text-slate-900 focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400 transition-colors <?= $isReadonly ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-white' ?>"
                            />
                            <span class="text-slate-400 text-xs w-16"><?= $plan['billing_cycle'] === 'monthly' ? '/mes' : ($plan['billing_cycle'] === 'yearly' ? '/año' : '') ?></span>
                        </div>
                    </div>
                    <?php endforeach ?>
                </div>
            </div>
        </div>

        <!-- Save -->
        <div class="flex justify-end">
            <button
                type="submit"
                class="flex items-center gap-2 px-8 py-3 rounded-xl font-bold text-white text-sm transition-all active:scale-95 shadow-lg"
                style="background: linear-gradient(135deg, #4648d4 0%, #6063ee 100%)"
            >
                <span class="material-symbols-outlined text-base">save</span>
                Guardar configuración
            </button>
        </div>

    </form>
</div>

<?php include __DIR__ . '/_foot.php'; ?>
