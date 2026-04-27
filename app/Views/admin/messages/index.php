<?php $pageTitle = 'Mensajes'; include __DIR__ . '/../_head.php'; ?>

<div class="flex-1 p-8 overflow-y-auto">

    <!-- Header -->
    <div class="mb-8 flex items-center justify-between">
        <div>
            <h1 class="font-headline font-extrabold text-slate-900 text-2xl">Mensajes y reportes</h1>
            <p class="text-sm text-slate-500 mt-1">Bandeja de comunicaciones con usuarios</p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex gap-1 mb-6 bg-white rounded-xl p-1 border border-slate-100 shadow-sm w-fit">
        <a href="/admin/messages?status=open"
           class="flex items-center gap-2 px-5 py-2.5 rounded-lg text-sm font-semibold transition-colors <?= $status === 'open' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-500 hover:text-slate-900' ?>">
            <span class="material-symbols-outlined text-base" style="<?= $status === 'open' ? "font-variation-settings:'FILL' 1" : '' ?>">mark_email_unread</span>
            Abiertos
            <?php if ($openCount > 0): ?>
            <span class="<?= $status === 'open' ? 'bg-white/25 text-white' : 'bg-red-500 text-white' ?> text-[9px] font-black px-1.5 py-0.5 rounded-full"><?= (int)$openCount ?></span>
            <?php endif ?>
        </a>
        <a href="/admin/messages?status=closed"
           class="flex items-center gap-2 px-5 py-2.5 rounded-lg text-sm font-semibold transition-colors <?= $status === 'closed' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-500 hover:text-slate-900' ?>">
            <span class="material-symbols-outlined text-base">mark_email_read</span>
            Cerrados
            <span class="<?= $status === 'closed' ? 'bg-white/25 text-white' : 'bg-slate-200 text-slate-600' ?> text-[9px] font-black px-1.5 py-0.5 rounded-full"><?= (int)$closedCount ?></span>
        </a>
    </div>

    <!-- Message list -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        <?php if (empty($messages)): ?>
        <div class="flex flex-col items-center py-16 text-slate-400">
            <span class="material-symbols-outlined text-6xl mb-3 opacity-25">forum</span>
            <p class="text-base font-semibold text-slate-500">No hay mensajes <?= $status === 'open' ? 'abiertos' : 'cerrados' ?></p>
            <p class="text-sm text-slate-400 mt-1">
                <?= $status === 'open' ? 'Los mensajes de usuarios aparecerán aquí cuando los envíen desde la app.' : 'Los mensajes cerrados aparecerán aquí.' ?>
            </p>
        </div>
        <?php else: ?>
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-100">
                    <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Usuario</th>
                    <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Asunto</th>
                    <th class="text-left px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Tipo</th>
                    <th class="text-right px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Respuestas</th>
                    <th class="text-right px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wider">Fecha</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-50">
                <?php foreach ($messages as $msg):
                    $typeBadge = match($msg['type']) {
                        'report' => ['bg-orange-50 text-orange-700', 'Reporte'],
                        'bug'    => ['bg-red-50 text-red-700',    'Bug'],
                        default  => ['bg-blue-50 text-blue-700',   'Mensaje'],
                    };
                    $date = new DateTime($msg['created_at']);
                ?>
                <tr class="hover:bg-indigo-50/30 transition-colors cursor-pointer" onclick="window.location='/admin/messages/<?= (int)$msg['id'] ?>'">
                    <td class="px-6 py-4">
                        <span class="font-medium text-slate-900"><?= esc($msg['user_email']) ?></span>
                    </td>
                    <td class="px-6 py-4 font-semibold text-slate-800 max-w-xs truncate">
                        <?= esc($msg['subject']) ?>
                    </td>
                    <td class="px-6 py-4">
                        <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-bold <?= $typeBadge[0] ?>"><?= $typeBadge[1] ?></span>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <?php if ((int)$msg['reply_count'] > 0): ?>
                        <span class="inline-flex items-center gap-1 text-slate-500">
                            <span class="material-symbols-outlined text-sm">chat_bubble</span>
                            <?= (int)$msg['reply_count'] ?>
                        </span>
                        <?php else: ?>
                        <span class="text-slate-300">—</span>
                        <?php endif ?>
                    </td>
                    <td class="px-6 py-4 text-right text-slate-400 text-xs font-mono">
                        <?= $date->format('d/m/Y H:i') ?>
                    </td>
                </tr>
                <?php endforeach ?>
            </tbody>
        </table>
        <?php endif ?>
    </div>

</div>

<?php include __DIR__ . '/../_foot.php'; ?>
