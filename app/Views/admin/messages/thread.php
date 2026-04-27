<?php
$pageTitle = 'Hilo #' . (int)$message['id'];
$typeBadge = match($message['type']) {
    'report' => ['bg-orange-50 text-orange-700 border-orange-200', 'Reporte'],
    'bug'    => ['bg-red-50 text-red-700 border-red-200',          'Bug'],
    default  => ['bg-blue-50 text-blue-700 border-blue-200',       'Mensaje'],
};
include __DIR__ . '/../_head.php';
?>

<div class="flex-1 p-8 overflow-y-auto max-w-4xl">

    <!-- Back + header -->
    <div class="mb-6">
        <a href="/admin/messages" class="inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-indigo-600 mb-4 font-semibold transition-colors">
            <span class="material-symbols-outlined text-base">arrow_back</span>
            Volver a mensajes
        </a>
        <div class="flex items-start justify-between gap-4">
            <div>
                <div class="flex items-center gap-3 mb-2 flex-wrap">
                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-bold border <?= $typeBadge[0] ?>"><?= $typeBadge[1] ?></span>
                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-bold <?= $message['status'] === 'open' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' ?>">
                        <?= $message['status'] === 'open' ? 'Abierto' : 'Cerrado' ?>
                    </span>
                    <span class="text-xs text-slate-400">#<?= (int)$message['id'] ?></span>
                </div>
                <h1 class="font-headline font-extrabold text-slate-900 text-xl"><?= esc($message['subject']) ?></h1>
                <p class="text-sm text-slate-500 mt-1">
                    De <span class="font-semibold text-slate-700"><?= esc($message['user_email']) ?></span>
                    · <?= (new DateTime($message['created_at']))->format('d/m/Y \a \l\a\s H:i') ?>
                </p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <?php if ($message['status'] === 'open'): ?>
                <form method="POST" action="/admin/messages/<?= (int)$message['id'] ?>/close">
                    <button type="submit" class="flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-colors">
                        <span class="material-symbols-outlined text-base">check_circle</span>
                        Cerrar hilo
                    </button>
                </form>
                <?php else: ?>
                <form method="POST" action="/admin/messages/<?= (int)$message['id'] ?>/reopen">
                    <button type="submit" class="flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-semibold bg-indigo-50 text-indigo-600 hover:bg-indigo-100 transition-colors">
                        <span class="material-symbols-outlined text-base">refresh</span>
                        Reabrir
                    </button>
                </form>
                <?php endif ?>
            </div>
        </div>
    </div>

    <!-- Thread timeline -->
    <div class="space-y-4 mb-8">

        <!-- Mensaje original -->
        <div class="flex gap-4">
            <div class="w-8 h-8 rounded-full bg-slate-200 flex items-center justify-center shrink-0 mt-1">
                <span class="material-symbols-outlined text-slate-500 text-base" style="font-variation-settings:'FILL' 1">person</span>
            </div>
            <div class="flex-1">
                <div class="flex items-center gap-2 mb-2">
                    <span class="text-sm font-bold text-slate-900"><?= esc($message['user_email']) ?></span>
                    <span class="text-xs text-slate-400"><?= (new DateTime($message['created_at']))->format('d/m/Y H:i') ?></span>
                </div>
                <div class="bg-white border border-slate-200 rounded-2xl rounded-tl-sm p-5 shadow-sm">
                    <p class="text-slate-700 leading-relaxed whitespace-pre-wrap"><?= esc($message['body']) ?></p>
                </div>
            </div>
        </div>

        <!-- Replies -->
        <?php foreach ($replies as $reply): ?>
        <?php if ($reply['from_admin']): ?>
        <!-- Admin reply — right side -->
        <div class="flex gap-4 flex-row-reverse">
            <div class="w-8 h-8 rounded-full bg-indigo-600 flex items-center justify-center shrink-0 mt-1">
                <span class="material-symbols-outlined text-white text-base" style="font-variation-settings:'FILL' 1">admin_panel_settings</span>
            </div>
            <div class="flex-1">
                <div class="flex items-center gap-2 mb-2 justify-end">
                    <span class="text-xs text-slate-400"><?= (new DateTime($reply['created_at']))->format('d/m/Y H:i') ?></span>
                    <span class="text-sm font-bold text-indigo-600">Tú (admin)</span>
                </div>
                <div class="bg-indigo-600 rounded-2xl rounded-tr-sm p-5 shadow-sm">
                    <p class="text-white leading-relaxed whitespace-pre-wrap"><?= esc($reply['body']) ?></p>
                </div>
            </div>
        </div>
        <?php else: ?>
        <!-- User reply -->
        <div class="flex gap-4">
            <div class="w-8 h-8 rounded-full bg-slate-200 flex items-center justify-center shrink-0 mt-1">
                <span class="material-symbols-outlined text-slate-500 text-base" style="font-variation-settings:'FILL' 1">person</span>
            </div>
            <div class="flex-1">
                <div class="flex items-center gap-2 mb-2">
                    <span class="text-sm font-bold text-slate-900"><?= esc($message['user_email']) ?></span>
                    <span class="text-xs text-slate-400"><?= (new DateTime($reply['created_at']))->format('d/m/Y H:i') ?></span>
                </div>
                <div class="bg-white border border-slate-200 rounded-2xl rounded-tl-sm p-5 shadow-sm">
                    <p class="text-slate-700 leading-relaxed whitespace-pre-wrap"><?= esc($reply['body']) ?></p>
                </div>
            </div>
        </div>
        <?php endif ?>
        <?php endforeach ?>

    </div>

    <!-- Reply form -->
    <?php if ($message['status'] === 'open'): ?>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
        <h3 class="font-headline font-bold text-slate-900 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-indigo-500 text-xl" style="font-variation-settings:'FILL' 1">reply</span>
            Responder
        </h3>
        <form method="POST" action="/admin/messages/<?= (int)$message['id'] ?>/reply">
            <textarea
                name="body"
                required
                rows="5"
                placeholder="Escribe tu respuesta..."
                class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-slate-800 placeholder-slate-400 focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400 transition-colors text-sm resize-none mb-4"
            ></textarea>
            <div class="flex justify-end">
                <button
                    type="submit"
                    class="flex items-center gap-2 px-6 py-3 rounded-xl font-bold text-white text-sm transition-all active:scale-95"
                    style="background: linear-gradient(135deg, #4648d4 0%, #6063ee 100%)"
                >
                    <span class="material-symbols-outlined text-base">send</span>
                    Enviar respuesta
                </button>
            </div>
        </form>
    </div>
    <?php else: ?>
    <div class="bg-slate-50 border border-slate-200 rounded-2xl p-6 text-center text-slate-400">
        <span class="material-symbols-outlined text-3xl mb-2 block opacity-40">lock</span>
        <p class="text-sm font-medium">Este hilo está cerrado.</p>
        <form method="POST" action="/admin/messages/<?= (int)$message['id'] ?>/reopen" class="mt-3">
            <button type="submit" class="text-sm text-indigo-500 hover:underline font-semibold">Reabrir para responder</button>
        </form>
    </div>
    <?php endif ?>

</div>

<?php include __DIR__ . '/../_foot.php'; ?>
