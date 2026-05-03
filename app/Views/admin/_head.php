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
    <link rel="icon" type="image/svg+xml" href="/assets/front/img/logo-clean.svg" />
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .font-headline { font-family: 'Manrope', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; user-select: none; }
        /* iOS safe area for bottom nav */
        .pb-safe { padding-bottom: max(0.75rem, env(safe-area-inset-bottom)); }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 min-h-screen flex">

<?php
$navItems = [
    ['key' => 'dashboard', 'icon' => 'dashboard', 'label' => 'Dashboard',  'mobileLabel' => 'Inicio',    'href' => '/admin/dashboard'],
    ['key' => 'users',     'icon' => 'group',     'label' => 'Usuarios',   'mobileLabel' => 'Usuarios',  'href' => '/admin/users'],
    ['key' => 'messages',  'icon' => 'forum',     'label' => 'Mensajes',   'mobileLabel' => 'Mensajes',  'href' => '/admin/messages'],
    ['key' => 'faqs',      'icon' => 'help',      'label' => 'FAQs',       'mobileLabel' => 'FAQs',      'href' => '/admin/faqs'],
    ['key' => 'settings',  'icon' => 'settings',  'label' => 'Configuración','mobileLabel'=> 'Ajustes',  'href' => '/admin/settings'],
];
$currentNav = $activeNav ?? '';
?>

<!-- ═══ DESKTOP SIDEBAR (md+) ═══ -->
<aside class="hidden md:flex w-56 shrink-0 bg-slate-900 text-white flex-col h-screen sticky top-0 z-20">
    <div class="flex items-center gap-2.5 px-5 h-16 border-b border-slate-700/60 shrink-0">
        <img src="/assets/front/img/logo-clean.svg" alt="OpoTime" class="h-7 w-auto brightness-0 invert" />
        <div class="text-[10px] text-slate-400 font-semibold uppercase tracking-widest">Admin</div>
    </div>

    <nav class="p-3 space-y-0.5 flex-1 overflow-y-auto">
        <?php foreach ($navItems as $item):
            $active = $currentNav === $item['key'];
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

<!-- ═══ MOBILE TOP BAR ═══ -->
<header class="md:hidden fixed top-0 inset-x-0 z-30 bg-slate-900 h-14 flex items-center justify-between px-4 shrink-0">
    <div class="flex items-center gap-2.5">
        <img src="/assets/front/img/logo-clean.svg" alt="OpoTime" class="h-6 w-auto brightness-0 invert" />
        <span class="text-white text-sm font-bold font-headline">Admin</span>
    </div>
    <div class="flex items-center gap-3">
        <?php if (($openMessages ?? 0) > 0): ?>
        <a href="/admin/messages" class="relative text-slate-400">
            <span class="material-symbols-outlined text-xl" style="font-variation-settings:'FILL' 1">forum</span>
            <span class="absolute -top-1 -right-1 bg-red-500 text-white text-[9px] font-black w-4 h-4 rounded-full flex items-center justify-center"><?= min((int)$openMessages, 9) ?></span>
        </a>
        <?php endif ?>
        <span class="text-slate-400 text-xs font-medium truncate max-w-[140px]"><?= esc($pageTitle ?? '') ?></span>
        <a href="/admin/logout" class="text-slate-400 hover:text-white transition-colors">
            <span class="material-symbols-outlined text-xl">logout</span>
        </a>
    </div>
</header>

<!-- ═══ MOBILE BOTTOM NAV ═══ -->
<nav class="md:hidden fixed bottom-0 inset-x-0 z-30 bg-slate-900 border-t border-slate-700/60">
    <div class="flex pb-safe">
        <?php foreach ($navItems as $item):
            $active = $currentNav === $item['key'];
        ?>
        <a href="<?= $item['href'] ?>"
           class="flex-1 flex flex-col items-center justify-center pt-2 pb-1 gap-0.5 transition-colors <?= $active ? 'text-indigo-400' : 'text-slate-500 hover:text-slate-300' ?>">
            <span class="material-symbols-outlined text-[22px]" style="<?= $active ? "font-variation-settings:'FILL' 1" : '' ?>"><?= $item['icon'] ?></span>
            <span class="text-[10px] font-semibold leading-none"><?= $item['mobileLabel'] ?></span>
            <?php if ($item['key'] === 'messages' && ($openMessages ?? 0) > 0): ?>
            <span class="absolute mt-0 ml-3 bg-red-500 text-white text-[8px] font-black w-3.5 h-3.5 rounded-full flex items-center justify-center"><?= min((int)$openMessages, 9) ?></span>
            <?php endif ?>
        </a>
        <?php endforeach ?>
    </div>
</nav>

<!-- ═══ MAIN CONTENT ═══ -->
<!-- pt-14: space for mobile top bar | pb-20: space for mobile bottom nav -->
<div class="flex-1 min-w-0 flex flex-col pt-14 md:pt-0 pb-20 md:pb-0">
