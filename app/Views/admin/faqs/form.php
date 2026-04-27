<?php
$pageTitle = $faq ? 'Editar FAQ' : 'Nueva FAQ';
include __DIR__ . '/../_head.php';
?>

<div class="flex-1 p-8 overflow-y-auto max-w-2xl">

    <div class="mb-6">
        <a href="/admin/faqs" class="inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-indigo-600 mb-4 font-semibold transition-colors">
            <span class="material-symbols-outlined text-base">arrow_back</span>
            Volver a FAQs
        </a>
        <h1 class="font-headline font-extrabold text-slate-900 text-2xl">
            <?= $faq ? 'Editar pregunta' : 'Nueva pregunta frecuente' ?>
        </h1>
    </div>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
        <form method="POST" action="<?= $faq ? '/admin/faqs/' . (int)$faq['id'] : '/admin/faqs' ?>" class="space-y-5">

            <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700">Pregunta</label>
                <input
                    type="text"
                    name="question"
                    required
                    value="<?= esc($faq['question'] ?? '') ?>"
                    placeholder="¿Cómo funciona...?"
                    class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400 transition-colors"
                />
            </div>

            <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-700">Respuesta</label>
                <textarea
                    name="answer"
                    required
                    rows="6"
                    placeholder="Escribe la respuesta detallada..."
                    class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm text-slate-800 placeholder-slate-400 focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400 transition-colors resize-none"
                ><?= esc($faq['answer'] ?? '') ?></textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-slate-700">Orden de visualización</label>
                    <input
                        type="number"
                        name="display_order"
                        min="0"
                        value="<?= (int)($faq['display_order'] ?? 0) ?>"
                        class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900 focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400 transition-colors"
                    />
                </div>
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-slate-700">Estado</label>
                    <select
                        name="is_active"
                        class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm text-slate-900 focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400 transition-colors"
                    >
                        <option value="1" <?= ($faq['is_active'] ?? 1) == 1 ? 'selected' : '' ?>>Visible</option>
                        <option value="0" <?= ($faq['is_active'] ?? 1) == 0 ? 'selected' : '' ?>>Oculta</option>
                    </select>
                </div>
            </div>

            <div class="flex justify-end gap-3 pt-2">
                <a href="/admin/faqs"
                   class="px-5 py-2.5 rounded-xl text-sm font-semibold text-slate-500 hover:bg-slate-100 transition-colors">
                    Cancelar
                </a>
                <button
                    type="submit"
                    class="flex items-center gap-2 px-6 py-2.5 rounded-xl font-bold text-white text-sm transition-all active:scale-95 shadow"
                    style="background: linear-gradient(135deg, #4648d4 0%, #6063ee 100%)"
                >
                    <span class="material-symbols-outlined text-base">save</span>
                    <?= $faq ? 'Guardar cambios' : 'Crear FAQ' ?>
                </button>
            </div>
        </form>
    </div>

</div>

<?php include __DIR__ . '/../_foot.php'; ?>
