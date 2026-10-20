<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin Login — OpoTime</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .font-headline { font-family: 'Manrope', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
    </style>
</head>
<body class="min-h-screen bg-slate-950 flex items-center justify-center px-4">
    <div class="w-full max-w-sm">
        <div class="text-center mb-8">
            <span class="material-symbols-outlined text-indigo-400 text-5xl" style="font-variation-settings:'FILL' 1">admin_panel_settings</span>
            <h1 class="font-headline font-extrabold text-white text-2xl mt-3">Panel de administración</h1>
            <p class="text-slate-500 text-sm mt-1">OpoTime</p>
        </div>

        <?php if (!empty($error)): ?>
        <div class="mb-4 flex items-center gap-2 bg-red-950/60 border border-red-800/50 text-red-400 px-4 py-3 rounded-xl text-sm">
            <span class="material-symbols-outlined text-base">error</span>
            <?= esc($error) ?>
        </div>
        <?php endif ?>

        <form method="POST" action="/admin/login" class="bg-slate-900 rounded-2xl p-8 border border-slate-800 space-y-5">
            <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-300">Email</label>
                <input
                    type="email"
                    name="email"
                    required
                    autofocus
                    class="w-full bg-slate-800 border border-slate-700 rounded-xl px-4 py-3 text-white placeholder-slate-500 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors text-sm"
                    placeholder="admin@ejemplo.com"
                />
            </div>
            <div class="space-y-1.5">
                <label class="block text-sm font-semibold text-slate-300">Contraseña</label>
                <input
                    type="password"
                    name="password"
                    required
                    class="w-full bg-slate-800 border border-slate-700 rounded-xl px-4 py-3 text-white placeholder-slate-500 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors text-sm"
                    placeholder="••••••••"
                />
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-400 cursor-pointer select-none">
                <input
                    type="checkbox"
                    name="remember"
                    value="1"
                    class="rounded border-slate-600 bg-slate-800 text-indigo-500 focus:ring-indigo-500 focus:ring-offset-slate-900"
                />
                Recordarme
            </label>
            <button
                type="submit"
                class="w-full py-3 rounded-xl font-bold text-white text-sm transition-all active:scale-[0.98]"
                style="background: linear-gradient(135deg, #4648d4 0%, #6063ee 100%)"
            >
                Acceder
            </button>
        </form>
    </div>
</body>
</html>
