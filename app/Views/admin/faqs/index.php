<?php $pageTitle = 'FAQs'; include __DIR__ . '/../_head.php'; ?>

<div class="flex-1 p-8 overflow-y-auto">

    <div class="mb-8 flex items-center justify-between">
        <div>
            <h1 class="font-headline font-extrabold text-slate-900 text-2xl">Preguntas frecuentes</h1>
            <p class="text-sm text-slate-500 mt-1">Gestiona las FAQs que ven los usuarios en la sección de Ayuda.</p>
        </div>
        <a href="/admin/faqs/create"
           class="flex items-center gap-2 px-5 py-2.5 rounded-xl font-bold text-white text-sm transition-all active:scale-95 shadow"
           style="background: linear-gradient(135deg, #4648d4 0%, #6063ee 100%)">
            <span class="material-symbols-outlined text-base">add</span>
            Nueva FAQ
        </a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        <?php if (empty($faqs)): ?>
        <div class="flex flex-col items-center py-16 text-slate-400">
            <span class="material-symbols-outlined text-6xl mb-3 opacity-25">help</span>
            <p class="text-base font-semibold text-slate-500">No hay FAQs todavía</p>
            <p class="text-sm text-slate-400 mt-1">Crea la primera pregunta frecuente para los usuarios.</p>
        </div>
        <?php else: ?>
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-100">
                    <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider w-10">#</th>
                    <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Pregunta</th>
                    <th class="text-center px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider w-24">Estado</th>
                    <th class="text-right px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider w-28">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($faqs as $faq): ?>
                <tr class="hover:bg-slate-50/60 transition-colors">
                    <td class="px-6 py-4 text-slate-400 text-xs font-mono"><?= (int)$faq['display_order'] ?></td>
                    <td class="px-6 py-4">
                        <p class="font-semibold text-slate-800"><?= esc($faq['question']) ?></p>
                        <p class="text-slate-400 text-xs mt-0.5 line-clamp-1"><?= esc($faq['answer']) ?></p>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-bold <?= $faq['is_active'] ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' ?>">
                            <?= $faq['is_active'] ? 'Visible' : 'Oculta' ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <div class="flex items-center justify-end gap-2">
                            <a href="/admin/faqs/<?= (int)$faq['id'] ?>/edit"
                               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold text-indigo-600 hover:bg-indigo-50 transition-colors">
                                <span class="material-symbols-outlined text-sm">edit</span>
                                Editar
                            </a>
                            <form method="POST" action="/admin/faqs/<?= (int)$faq['id'] ?>/delete"
                                  onsubmit="return confirm('¿Eliminar esta FAQ?')">
                                <button type="submit"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold text-red-500 hover:bg-red-50 transition-colors">
                                    <span class="material-symbols-outlined text-sm">delete</span>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        <?php endif ?>
    </div>

</div>

<?php include __DIR__ . '/../_foot.php'; ?>
