<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin · <?= esc($pageTitle ?? 'Panel') ?> — OpoTime</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .font-headline { font-family: 'Manrope', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; user-select: none; }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 min-h-screen flex">

<!-- Sidebar -->
<aside class="w-56 shrink-0 bg-slate-900 text-white flex flex-col h-screen sticky top-0 z-20">
    <div class="flex items-center gap-2.5 px-5 h-16 border-b border-slate-700/60 shrink-0">
        <span class="material-symbols-outlined text-indigo-400 text-xl" style="font-variation-settings:'FILL' 1">admin_panel_settings</span>
        <div>
            <div class="font-headline font-bold text-white text-sm leading-none">Admin</div>
            <div class="text-[10px] text-slate-500 mt-0.5">OpoTime</div>
        </div>
    </div>

    <nav class="p-3 space-y-0.5 flex-1 overflow-y-auto">
        <?php
        $navItems = [
            ['key' => 'dashboard', 'icon' => 'dashboard',    'label' => 'Dashboard',     'href' => '/admin/dashboard'],
            ['key' => 'messages',  'icon' => 'forum',        'label' => 'Mensajes',      'href' => '/admin/messages'],
            ['key' => 'faqs',      'icon' => 'help',         'label' => 'FAQs',          'href' => '/admin/faqs'],
            ['key' => 'settings',  'icon' => 'settings',     'label' => 'Configuración', 'href' => '/admin/settings'],
        ];
        foreach ($navItems as $item):
            $active = ($activeNav ?? '') === $item['key'];
        ?>
        <a href="<?= $item['href'] ?>"
           class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors <?= $active ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:bg-slate-800 hover:text-white' ?>">
            <span class="material-symbols-outlined text-[20px]" style="<?= $active ? "font-variation-settings:'FILL' 1" : '' ?>"><?= $item['icon'] ?></span>
            <span class="flex-1"><?= $item['label'] ?></span>
            <?php if ($item['key'] === 'messages' && ($openMessages ?? 0) > 0): ?>
            <span class="bg-red-500 text-white text-[9px] font-black px-1.5 py-0.5 rounded-full min-w-[18px] text-center"><?= (int)$openMessages ?></span>
            <?php endif ?>
        </a>
        <?php endforeach ?>
    </nav>

    <div class="p-3 border-t border-slate-700/60 shrink-0">
        <div class="px-3 py-1 text-[11px] text-slate-500 truncate mb-1"><?= esc($adminEmail ?? '') ?></div>
        <a href="/admin/logout" class="flex items-center gap-3 px-3 py-2 rounded-xl text-sm font-semibold text-slate-500 hover:text-white hover:bg-slate-800 transition-colors">
            <span class="material-symbols-outlined text-base">logout</span>
            Cerrar sesión
        </a>
    </div>
</aside>

<!-- Main content -->
<div class="flex-1 min-w-0 flex flex-col">
