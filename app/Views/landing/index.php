<!DOCTYPE html>
<html class="light" lang="<?= esc($locale) ?>">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= esc(lang('Landing.nav_logo')) ?> | <?= esc(lang('Landing.hero_h1_main')) ?> <?= esc(lang('Landing.hero_h1_accent')) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />

    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script>
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        "on-error-container": "#93000a",
                        "inverse-on-surface": "#f0f1f2",
                        "primary-fixed-dim": "#c0c1ff",
                        "on-secondary-fixed": "#13144a",
                        "tertiary": "#904900",
                        "on-tertiary-container": "#fffbff",
                        "secondary-container": "#bdbefe",
                        "on-tertiary-fixed-variant": "#703700",
                        "on-tertiary-fixed": "#301400",
                        "on-secondary": "#ffffff",
                        "surface": "#f9f9fa",
                        "error": "#ba1a1a",
                        "on-error": "#ffffff",
                        "surface-variant": "#e2e2e3",
                        "secondary": "#575992",
                        "surface-container-highest": "#e2e2e3",
                        "on-primary-fixed": "#07006c",
                        "primary-container": "#6063ee",
                        "surface-tint": "#494bd6",
                        "surface-container": "#eeeeef",
                        "inverse-primary": "#c0c1ff",
                        "error-container": "#ffdad6",
                        "surface-container-low": "#f3f3f4",
                        "primary": "#4648d4",
                        "secondary-fixed": "#e1e0ff",
                        "surface-container-lowest": "#ffffff",
                        "on-background": "#1a1c1d",
                        "background": "#f9f9fa",
                        "outline": "#767586",
                        "on-surface-variant": "#464554",
                        "surface-bright": "#f9f9fa",
                        "surface-container-high": "#e8e8e9",
                        "tertiary-fixed": "#ffdcc5",
                        "tertiary-container": "#b55d00",
                        "inverse-surface": "#2f3132",
                        "on-surface": "#1a1c1d",
                        "tertiary-fixed-dim": "#ffb783",
                        "on-primary-container": "#fffbff",
                        "on-primary": "#ffffff",
                        "on-tertiary": "#ffffff",
                        "outline-variant": "#c7c4d7",
                        "on-primary-fixed-variant": "#2f2ebe",
                        "on-secondary-fixed-variant": "#404178",
                        "surface-dim": "#dadadb",
                        "secondary-fixed-dim": "#c0c1ff",
                        "primary-fixed": "#e1e0ff",
                        "on-secondary-container": "#494b83"
                    },
                    borderRadius: {
                        "DEFAULT": "0.25rem",
                        "lg": "0.5rem",
                        "xl": "0.75rem",
                        "full": "9999px"
                    },
                    fontFamily: {
                        "headline": ["Manrope"],
                        "body": ["Inter"],
                        "label": ["Inter"]
                    }
                }
            }
        }
    </script>
    <style>
        html { scroll-behavior: smooth; scroll-padding-top: 5rem; }
        body { font-family: 'Inter', sans-serif; background-color: #f9f9fa; color: #1a1c1d; }
        .font-headline { font-family: 'Manrope', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .glass-card { background: rgba(255,255,255,0.7); backdrop-filter: blur(12px); }
        .primary-gradient { background: linear-gradient(135deg, #4648d4 0%, #6063ee 100%); }
        .ghost-border { border: 1px solid rgba(199,196,215,0.15); }
        .nav-anchor { color: #64748b; font-size: 0.875rem; font-weight: 500; transition: color 0.2s; }
        .nav-anchor:hover { color: #6366f1; }
        .nav-anchor.is-active { color: #4648d4; font-weight: 600; border-bottom: 2px solid #4648d4; padding-bottom: 2px; }
    </style>
</head>
<body class="bg-surface text-on-surface selection:bg-primary-container selection:text-on-primary-container">

<!-- Nav -->
<nav class="fixed top-0 w-full z-50 bg-white/70 dark:bg-slate-950/70 backdrop-blur-md">
    <div class="flex justify-between items-center max-w-7xl mx-auto px-6 h-20">
        <div class="text-xl font-bold tracking-tight text-indigo-600 dark:text-indigo-400 font-headline">
            <?= esc(lang('Landing.nav_logo')) ?>
        </div>
        <div class="hidden md:flex items-center gap-8">
            <a href="#methodology" data-section="methodology" class="nav-anchor"><?= esc(lang('Landing.nav_methodology')) ?></a>
            <a href="#features"    data-section="features"    class="nav-anchor"><?= esc(lang('Landing.nav_features')) ?></a>
            <a href="#pricing"     data-section="pricing"     class="nav-anchor"><?= esc(lang('Landing.nav_pricing')) ?></a>
        </div>
        <div class="flex items-center gap-4">
            <a href="<?= esc($appUrl) ?>/login" class="hidden md:block text-slate-600 dark:text-slate-400 font-medium hover:bg-slate-50 px-4 py-2 rounded-lg transition-all active:scale-95">
                <?= esc(lang('Landing.nav_login')) ?>
            </a>
            <a href="<?= esc($appUrl) ?>/register" class="primary-gradient text-white px-6 py-2.5 rounded-lg font-semibold shadow-sm hover:opacity-90 transition-all active:scale-95">
                <?= esc(lang('Landing.nav_cta')) ?>
            </a>
        </div>
    </div>
</nav>

<main class="pt-20">

    <!-- Hero -->
    <section class="relative overflow-hidden px-6 pt-24 pb-32 md:pt-32 md:pb-48">
        <div class="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
            <div class="z-10 text-center lg:text-left">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-primary-fixed text-on-primary-fixed text-xs font-bold tracking-wider uppercase mb-6">
                    <span class="material-symbols-outlined text-sm" style="font-variation-settings:'FILL' 1;">bolt</span>
                    <?= esc(lang('Landing.hero_badge')) ?>
                </span>
                <h1 class="font-headline text-5xl md:text-7xl font-extrabold tracking-tight mb-8 leading-[1.1] text-on-surface">
                    <?= esc(lang('Landing.hero_h1_main')) ?><br/>
                    <span class="text-primary"><?= esc(lang('Landing.hero_h1_accent')) ?></span>
                </h1>
                <p class="text-on-surface-variant text-xl md:text-2xl leading-relaxed mb-10 max-w-2xl mx-auto lg:mx-0">
                    <?= esc(lang('Landing.hero_lead')) ?>
                </p>
                <div class="flex flex-col sm:flex-row gap-4 justify-center lg:justify-start">
                    <a href="<?= esc($appUrl) ?>/register" class="primary-gradient text-white px-8 py-4 rounded-xl font-bold text-lg shadow-lg hover:shadow-xl transition-all active:scale-95">
                        <?= esc(lang('Landing.hero_btn_primary')) ?>
                    </a>
                    <a href="#methodology" class="bg-surface-container-lowest ghost-border text-on-surface px-8 py-4 rounded-xl font-bold text-lg hover:bg-surface-container-low transition-all">
                        <?= esc(lang('Landing.hero_btn_secondary')) ?>
                    </a>
                </div>
            </div>
            <div class="relative lg:scale-105">
                <div class="absolute -top-12 -left-12 w-64 h-64 bg-primary-container/20 rounded-full blur-3xl"></div>
                <div class="absolute -bottom-12 -right-12 w-64 h-64 bg-secondary-container/20 rounded-full blur-3xl"></div>
                <!-- App mockup — replica fiel del dashboard real -->
                <div class="rounded-2xl shadow-2xl overflow-hidden ghost-border" style="background:#fff;pointer-events:none;user-select:none">
                    <!-- Browser chrome -->
                    <div style="background:#f3f3f4;border-bottom:1px solid rgba(199,196,215,0.4);padding:8px 12px;display:flex;align-items:center;gap:8px">
                        <div style="display:flex;gap:5px">
                            <div style="width:10px;height:10px;border-radius:50%;background:#ba1a1a;opacity:0.45"></div>
                            <div style="width:10px;height:10px;border-radius:50%;background:#904900;opacity:0.45"></div>
                            <div style="width:10px;height:10px;border-radius:50%;background:#4648d4;opacity:0.45"></div>
                        </div>
                        <div style="flex:1;background:#eeeeef;border-radius:100px;padding:3px 10px;font-size:10px;color:#767586;text-align:center;font-family:'Inter',sans-serif">
                            app.cognitivearchitect.com
                        </div>
                    </div>
                    <!-- App shell -->
                    <div style="display:flex;font-family:'Inter',sans-serif;font-size:11px;background:#f9f9fa;min-height:360px">
                        <!-- Sidebar -->
                        <aside style="width:128px;flex-shrink:0;background:#ffffff;border-right:1px solid rgba(199,196,215,0.4);display:flex;flex-direction:column">
                            <div style="display:flex;align-items:center;gap:5px;padding:0 10px;height:38px;border-bottom:1px solid rgba(199,196,215,0.4)">
                                <span class="material-symbols-outlined" style="color:#4648d4;font-size:15px;font-variation-settings:'FILL' 1">school</span>
                                <span style="font-family:'Manrope',sans-serif;font-weight:700;color:#4648d4;font-size:10px;letter-spacing:-0.01em">OpoTime</span>
                            </div>
                            <nav style="padding:6px;flex:1;display:flex;flex-direction:column;gap:2px">
                                <div style="display:flex;align-items:center;gap:7px;padding:6px 8px;border-radius:8px;background:#bdbefe;color:#494b83;font-weight:600">
                                    <span class="material-symbols-outlined" style="font-size:14px;font-variation-settings:'FILL' 1">today</span>Hoy
                                </div>
                                <div style="display:flex;align-items:center;gap:7px;padding:6px 8px;border-radius:8px;color:#464554;font-weight:600">
                                    <span class="material-symbols-outlined" style="font-size:14px">menu_book</span>Temas
                                </div>
                                <div style="display:flex;align-items:center;gap:7px;padding:6px 8px;border-radius:8px;color:#464554;font-weight:600">
                                    <span class="material-symbols-outlined" style="font-size:14px">quiz</span>Simulacros
                                </div>
                            </nav>
                            <div style="padding:6px;border-top:1px solid rgba(199,196,215,0.4)">
                                <div style="padding:3px 8px;font-size:9px;color:#464554;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">usuario@ejemplo.com</div>
                            </div>
                        </aside>
                        <!-- Main -->
                        <main style="flex:1;padding:14px;overflow:hidden">
                            <h2 style="font-family:'Manrope',sans-serif;font-weight:800;color:#1a1c1d;font-size:13px;margin:0 0 10px">Domingo, 26 de abril</h2>
                            <!-- Bento: progress + days -->
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;margin-bottom:6px">
                                <div style="grid-column:span 2;background:#fff;padding:10px 12px;border-radius:10px">
                                    <span style="display:inline-block;background:#bdbefe;color:#494b83;font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:1px 7px;border-radius:100px;margin-bottom:5px">Progreso del temario</span>
                                    <div style="display:flex;align-items:baseline;gap:5px">
                                        <span style="font-family:'Manrope',sans-serif;font-size:34px;font-weight:900;color:#1a1c1d;line-height:1">67%</span>
                                        <span style="font-size:9px;color:#464554">del temario consolidado</span>
                                    </div>
                                    <div style="height:4px;background:#e8e8e9;border-radius:100px;margin-top:5px">
                                        <div style="height:100%;width:67%;background:#4648d4;border-radius:100px"></div>
                                    </div>
                                    <p style="font-size:9px;color:#464554;margin:3px 0 0">24 de 36 temas dominados</p>
                                </div>
                                <div style="background:#fff;padding:10px;border-radius:10px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center">
                                    <p style="font-size:8px;color:#464554;text-transform:uppercase;letter-spacing:.05em;margin:0 0 2px">Días</p>
                                    <span style="font-family:'Manrope',sans-serif;font-size:34px;font-weight:900;color:#1a1c1d;line-height:1">127</span>
                                    <p style="font-size:9px;font-weight:700;color:#4648d4;margin:2px 0 0">para el examen</p>
                                </div>
                            </div>
                            <!-- Probability -->
                            <div style="background:#fff;padding:8px 12px;border-radius:10px;margin-bottom:6px;display:flex;align-items:center;gap:10px">
                                <div style="flex:1">
                                    <span style="display:inline-block;background:rgba(144,73,0,.1);color:#904900;font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:1px 7px;border-radius:100px;margin-bottom:3px">Prob. en el sorteo</span>
                                    <div style="display:flex;align-items:baseline;gap:5px">
                                        <span style="font-family:'Manrope',sans-serif;font-size:22px;font-weight:900;color:#1a1c1d;line-height:1">82%</span>
                                        <span style="font-size:9px;color:#464554">de sacar un tema que sabes</span>
                                    </div>
                                </div>
                                <div style="position:relative;width:40px;height:40px;flex-shrink:0">
                                    <svg viewBox="0 0 36 36" style="width:100%;height:100%;transform:rotate(-90deg)">
                                        <circle cx="18" cy="18" r="15.9" fill="none" stroke="#e8e8e9" stroke-width="3.5"/>
                                        <circle cx="18" cy="18" r="15.9" fill="none" stroke="#904900" stroke-width="3.5" stroke-dasharray="82 100" stroke-linecap="round"/>
                                    </svg>
                                    <span style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:8px;font-weight:900;color:#1a1c1d">82%</span>
                                </div>
                            </div>
                            <!-- Plan del día -->
                            <div style="display:flex;align-items:baseline;gap:6px;margin-bottom:5px">
                                <h3 style="font-family:'Manrope',sans-serif;font-weight:700;font-size:11px;color:#1a1c1d;margin:0">Plan del día</h3>
                                <span style="font-size:9px;color:#464554">3 de 3 temas</span>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:4px">
                                <?php foreach ([
                                    'Tema 3: El Gobierno y la Administración',
                                    'Tema 7: Derechos fundamentales y libertades',
                                    'Tema 12: La Unión Europea — instituciones',
                                ] as $topicLabel): ?>
                                <div style="background:#fff;border-radius:7px;display:flex;align-items:stretch;overflow:hidden">
                                    <div style="width:3px;background:#904900;flex-shrink:0"></div>
                                    <div style="padding:6px 9px;display:flex;align-items:center;justify-content:space-between;width:100%;gap:6px">
                                        <div>
                                            <div style="display:flex;align-items:center;gap:3px;margin-bottom:1px">
                                                <span class="material-symbols-outlined" style="color:#904900;font-size:10px;font-variation-settings:'FILL' 1">recommend</span>
                                                <span style="font-size:7px;font-weight:900;text-transform:uppercase;letter-spacing:.05em;color:#904900">Recomendado</span>
                                            </div>
                                            <p style="font-family:'Manrope',sans-serif;font-size:9.5px;font-weight:700;color:#1a1c1d;margin:0"><?= esc($topicLabel) ?></p>
                                        </div>
                                        <div style="background:linear-gradient(135deg,#4648d4,#6063ee);color:#fff;font-weight:700;font-size:8px;padding:3px 9px;border-radius:5px;flex-shrink:0">Estudiar</div>
                                    </div>
                                </div>
                                <?php endforeach ?>
                            </div>
                        </main>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Problem -->
    <section class="bg-surface-container-low py-32 px-6 overflow-hidden">
        <div class="max-w-7xl mx-auto">
            <div class="grid lg:grid-cols-12 gap-12 items-center">
                <div class="lg:col-span-5">
                    <h2 class="font-headline text-4xl md:text-5xl font-extrabold mb-8 text-on-background">
                        <?= esc(lang('Landing.problem_h2')) ?>
                    </h2>
                    <div class="space-y-8">
                        <div class="flex gap-4">
                            <span class="material-symbols-outlined text-error text-3xl">error</span>
                            <p class="text-on-surface-variant text-lg"><?= esc(lang('Landing.problem_pain1')) ?></p>
                        </div>
                        <div class="flex gap-4">
                            <span class="material-symbols-outlined text-error text-3xl">psychology_alt</span>
                            <p class="text-on-surface-variant text-lg"><?= esc(lang('Landing.problem_pain2')) ?></p>
                        </div>
                        <div class="flex gap-4">
                            <span class="material-symbols-outlined text-error text-3xl">timer_off</span>
                            <p class="text-on-surface-variant text-lg"><?= esc(lang('Landing.problem_pain3')) ?></p>
                        </div>
                    </div>
                </div>
                <div class="lg:col-span-7 relative">
                    <div class="font-headline text-[12rem] font-black text-surface-container-high absolute -top-24 -left-12 select-none pointer-events-none opacity-50">CHAOS</div>
                    <div class="relative z-10 space-y-4">
                        <?php foreach ([
                            ['psychology', 'error', 'problem_s1_title', 'problem_s1_text'],
                            ['bolt',  'error', 'problem_s2_title', 'problem_s2_text'],
                            ['table_chart', 'error', 'problem_s3_title', 'problem_s3_text'],
                        ] as [$icon, $color, $titleKey, $textKey]): ?>
                        <div class="bg-surface-container-lowest rounded-2xl ghost-border p-6 flex gap-5 items-start">
                            <div class="w-10 h-10 rounded-xl bg-error-container flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-error text-xl" style="font-variation-settings:'FILL' 1"><?= $icon ?></span>
                            </div>
                            <div>
                                <h3 class="font-headline font-bold text-on-surface mb-1"><?= esc(lang("Landing.{$titleKey}")) ?></h3>
                                <p class="text-on-surface-variant text-sm leading-relaxed"><?= esc(lang("Landing.{$textKey}")) ?></p>
                            </div>
                        </div>
                        <?php endforeach ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Solution -->
    <section class="py-32 px-6" id="methodology">
        <div class="max-w-7xl mx-auto">
            <div class="text-center mb-24">
                <h2 class="font-headline text-4xl md:text-5xl font-extrabold mb-6"><?= esc(lang('Landing.solution_h2')) ?></h2>
                <p class="text-on-surface-variant text-xl max-w-2xl mx-auto leading-relaxed"><?= esc(lang('Landing.solution_lead')) ?></p>
            </div>
        <div class="grid md:grid-cols-3 gap-8">
            <!-- Card 1 — full-width algorithm -->
            <div class="md:col-span-2 bg-surface-container-lowest p-8 rounded-3xl ghost-border relative overflow-hidden group h-96 flex flex-col justify-end">
                <!-- Curva de olvido de Ebbinghaus vs spaced repetition — SVG inline -->
                <svg class="absolute inset-0 w-full h-full opacity-[0.07] group-hover:opacity-[0.12] transition-opacity duration-700" viewBox="0 0 400 160" preserveAspectRatio="xMidYMid meet" aria-hidden="true">
                    <!-- Etiquetas de eje -->
                    <text x="4" y="14" font-size="9" fill="#464554" font-family="Inter,sans-serif">100%</text>
                    <text x="4" y="148" font-size="9" fill="#464554" font-family="Inter,sans-serif">0%</text>
                    <text x="340" y="155" font-size="9" fill="#464554" font-family="Inter,sans-serif">semanas →</text>
                    <!-- Ejes -->
                    <line x1="30" y1="10" x2="30" y2="145" stroke="#c7c4d7" stroke-width="1"/>
                    <line x1="30" y1="145" x2="395" y2="145" stroke="#c7c4d7" stroke-width="1"/>
                    <!-- Sin repaso: curva de olvido exponencial (declive suave) -->
                    <path d="M 30 18 C 80 22, 140 70, 220 105 S 330 132, 395 138" stroke="#767586" stroke-width="2" fill="none" stroke-dasharray="5 3" opacity="0.7"/>
                    <!-- Con repaso: sawtooth que sube en cada repaso y baja menos cada vez -->
                    <path d="M 30 18 L 90 52 L 90 24 L 160 55 L 160 27 L 230 57 L 230 30 L 305 58 L 305 33 L 395 55" stroke="#4648d4" stroke-width="2.5" fill="none" stroke-linejoin="round"/>
                    <!-- Puntos de repaso (círculos) -->
                    <circle cx="90"  cy="24" r="4" fill="#4648d4"/>
                    <circle cx="160" cy="27" r="4" fill="#4648d4"/>
                    <circle cx="230" cy="30" r="4" fill="#4648d4"/>
                    <circle cx="305" cy="33" r="4" fill="#4648d4"/>
                    <!-- Leyenda -->
                    <line x1="36" y1="162" x2="60" y2="162" stroke="#767586" stroke-width="2" stroke-dasharray="4 2"/>
                    <text x="64" y="166" font-size="8" fill="#767586" font-family="Inter,sans-serif">Sin repasos</text>
                    <line x1="140" y1="162" x2="164" y2="162" stroke="#4648d4" stroke-width="2.5"/>
                    <circle cx="152" cy="162" r="3" fill="#4648d4"/>
                    <text x="168" y="166" font-size="8" fill="#4648d4" font-family="Inter,sans-serif">Con Spaced Repetition</text>
                </svg>
                <div class="relative z-10">
                    <h3 class="font-headline text-2xl font-bold mb-3"><?= esc(lang('Landing.solution_c1_title')) ?></h3>
                    <p class="text-on-surface-variant max-w-md"><?= esc(lang('Landing.solution_c1_desc')) ?></p>
                </div>
            </div>
            <!-- Card 2 — data -->
            <div class="bg-primary p-8 rounded-3xl text-white relative overflow-hidden h-96 flex flex-col justify-between">
                <span class="material-symbols-outlined text-5xl" style="font-variation-settings:'FILL' 1;">query_stats</span>
                <div>
                    <h3 class="font-headline text-2xl font-bold mb-3"><?= esc(lang('Landing.solution_c2_title')) ?></h3>
                    <p class="text-primary-fixed/80"><?= esc(lang('Landing.solution_c2_desc')) ?></p>
                </div>
            </div>
            <!-- Card 3 — stat -->
            <div class="bg-secondary-container p-8 rounded-3xl text-on-secondary-container h-80 flex flex-col justify-between">
                <div class="font-headline text-4xl font-black"><?= esc(lang('Landing.solution_c3_stat')) ?></div>
                <div>
                    <h3 class="font-headline text-xl font-bold mb-2"><?= esc(lang('Landing.solution_c3_title')) ?></h3>
                    <p class="text-on-secondary-container/70 text-sm"><?= esc(lang('Landing.solution_c3_desc')) ?></p>
                </div>
            </div>
            <!-- Card 4 — automation -->
            <div class="md:col-span-2 bg-surface-container-low p-8 rounded-3xl ghost-border h-80 flex items-center gap-12">
                <div class="hidden sm:flex w-32 h-32 rounded-2xl primary-gradient shadow-lg shrink-0 items-center justify-center">
                    <span class="material-symbols-outlined text-white text-5xl">auto_awesome</span>
                </div>
                <div>
                    <h3 class="font-headline text-2xl font-bold mb-3"><?= esc(lang('Landing.solution_c4_title')) ?></h3>
                    <p class="text-on-surface-variant"><?= esc(lang('Landing.solution_c4_desc')) ?></p>
                </div>
            </div>
        </div>
        </div><!-- /max-w-7xl -->
    </section>

    <!-- Features -->
    <section class="bg-surface py-32 px-6" id="features">
        <div class="max-w-7xl mx-auto">
            <div class="flex flex-col md:flex-row justify-between items-end mb-20 gap-8">
                <div class="max-w-2xl">
                    <h2 class="font-headline text-4xl md:text-5xl font-extrabold mb-6"><?= esc(lang('Landing.features_h2')) ?></h2>
                    <p class="text-on-surface-variant text-lg leading-relaxed"><?= esc(lang('Landing.features_lead')) ?></p>
                </div>
            </div>
            <div class="grid md:grid-cols-3 gap-12">
                <div class="space-y-6">
                    <div class="w-12 h-12 rounded-xl bg-primary-container/10 flex items-center justify-center">
                        <span class="material-symbols-outlined text-primary text-2xl">traffic</span>
                    </div>
                    <h3 class="font-headline text-xl font-bold"><?= esc(lang('Landing.feat1_title')) ?></h3>
                    <p class="text-on-surface-variant leading-relaxed"><?= esc(lang('Landing.feat1_desc')) ?></p>
                </div>
                <div class="space-y-6">
                    <div class="w-12 h-12 rounded-xl bg-tertiary-container/10 flex items-center justify-center">
                        <span class="material-symbols-outlined text-tertiary text-2xl">trending_up</span>
                    </div>
                    <h3 class="font-headline text-xl font-bold"><?= esc(lang('Landing.feat2_title')) ?></h3>
                    <p class="text-on-surface-variant leading-relaxed"><?= esc(lang('Landing.feat2_desc')) ?></p>
                </div>
                <div class="space-y-6">
                    <div class="w-12 h-12 rounded-xl bg-secondary-container/20 flex items-center justify-center">
                        <span class="material-symbols-outlined text-secondary text-2xl">insights</span>
                    </div>
                    <h3 class="font-headline text-xl font-bold"><?= esc(lang('Landing.feat3_title')) ?></h3>
                    <p class="text-on-surface-variant leading-relaxed"><?= esc(lang('Landing.feat3_desc')) ?></p>
                </div>
            </div>
        </div>
    </section>

    <!-- Pricing -->
    <section class="py-32 px-6 bg-surface-container-low" id="pricing">
        <div class="max-w-5xl mx-auto">
            <div class="text-center mb-16">
                <h2 class="font-headline text-4xl md:text-5xl font-extrabold mb-6"><?= esc(lang('Landing.pricing_h2')) ?></h2>
                <p class="text-on-surface-variant text-lg max-w-2xl mx-auto"><?= esc(lang('Landing.pricing_lead')) ?></p>
            </div>

            <!-- Beta card -->
            <div class="primary-gradient rounded-3xl p-10 md:p-14 text-white mb-16 relative overflow-hidden">
                <div class="absolute top-6 right-6 bg-white/20 text-white text-xs font-bold uppercase tracking-widest px-3 py-1 rounded-full">
                    <?= esc(lang('Landing.beta_badge')) ?>
                </div>
                <div class="grid md:grid-cols-2 gap-10 items-center">
                    <div>
                        <div class="text-5xl md:text-6xl font-headline font-extrabold mb-4">0€</div>
                        <h3 class="font-headline text-2xl font-bold mb-4"><?= esc(lang('Landing.beta_title')) ?></h3>
                        <p class="text-primary-fixed/80 leading-relaxed mb-8"><?= esc(lang('Landing.beta_desc')) ?></p>
                        <a href="<?= esc($appUrl) ?>/register" class="inline-block bg-white text-primary px-8 py-4 rounded-xl font-bold text-lg shadow-lg hover:bg-surface-container-lowest transition-all active:scale-95">
                            <?= esc(lang('Landing.beta_cta')) ?>
                        </a>
                    </div>
                    <ul class="space-y-4">
                        <?php foreach (['pricing_feat1','pricing_feat2','pricing_feat3','pricing_feat4','pricing_feat5','pricing_feat6'] as $feat): ?>
                        <li class="flex items-center gap-3 text-sm font-medium">
                            <span class="material-symbols-outlined text-xl" style="font-variation-settings:'FILL' 1;">check_circle</span>
                            <?= esc(lang("Landing.{$feat}")) ?>
                        </li>
                        <?php endforeach ?>
                    </ul>
                </div>
                <p class="mt-10 pt-6 border-t border-white/20 text-primary-fixed/60 text-xs text-center flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-sm">schedule</span>
                    <?= esc(lang('Landing.beta_ends')) ?>
                </p>
            </div>

            <!-- Plans after beta -->
            <p class="text-center text-on-surface-variant font-semibold mb-2 uppercase text-xs tracking-widest"><?= esc(lang('Landing.after_beta')) ?></p>
            <p class="text-center text-on-surface-variant text-sm mb-10"><?= esc(lang('Landing.after_beta_desc')) ?></p>

            <div class="grid md:grid-cols-2 gap-8">
                <!-- Monthly -->
                <div class="bg-surface-container-lowest p-8 rounded-2xl ghost-border flex flex-col justify-between hover:scale-[1.01] transition-transform duration-300 opacity-80 hover:opacity-100">
                    <div>
                        <div class="font-headline text-lg font-bold text-on-surface-variant mb-2"><?= esc(lang('Landing.monthly_name')) ?></div>
                        <div class="text-3xl font-extrabold mb-6">
                            <?= number_format($monthlyPrice, 2, ',', '.') ?>€<span class="text-base text-on-surface-variant font-normal"><?= esc(lang('Landing.monthly_period')) ?></span>
                        </div>
                        <ul class="space-y-3 mb-8">
                            <?php foreach (['pricing_feat1','pricing_feat2','pricing_feat3','pricing_feat4','pricing_feat5','pricing_feat6'] as $feat): ?>
                            <li class="flex items-center gap-2 text-sm text-on-surface-variant">
                                <span class="material-symbols-outlined text-primary text-base">check_circle</span>
                                <?= esc(lang("Landing.{$feat}")) ?>
                            </li>
                            <?php endforeach ?>
                        </ul>
                    </div>
                    <a href="<?= esc($appUrl) ?>/register" class="block text-center w-full bg-surface-container-high py-3 rounded-xl font-bold text-sm hover:bg-surface-variant transition-colors">
                        <?= esc(lang('Landing.monthly_cta')) ?>
                    </a>
                </div>

                <!-- Yearly -->
                <div class="bg-surface-container-lowest p-8 rounded-2xl border-2 border-primary relative flex flex-col justify-between hover:scale-[1.01] transition-transform duration-300 opacity-80 hover:opacity-100">
                    <div class="absolute -top-3.5 left-1/2 -translate-x-1/2 bg-primary text-white px-4 py-1 rounded-full text-xs font-bold uppercase tracking-widest whitespace-nowrap">
                        <?= esc(lang('Landing.recommended')) ?>
                    </div>
                    <div>
                        <div class="font-headline text-lg font-bold text-primary mb-2"><?= esc(lang('Landing.yearly_name')) ?></div>
                        <div class="text-3xl font-extrabold mb-1">
                            <?= number_format($yearlyPrice, 2, ',', '.') ?>€<span class="text-base text-on-surface-variant font-normal"><?= esc(lang('Landing.yearly_period')) ?></span>
                        </div>
                        <div class="flex gap-3 items-center mb-6">
                            <span class="text-sm font-bold text-tertiary">≈ <?= number_format($yearlyEquiv, 2, ',', '.') ?>€/mes</span>
                            <span class="bg-secondary-container text-on-secondary-container text-[10px] font-bold px-2 py-0.5 rounded uppercase">Ahorra <?= number_format($yearlySavings, 2, ',', '.') ?>€</span>
                        </div>
                        <ul class="space-y-3 mb-8">
                            <?php foreach (['pricing_feat1','pricing_feat2','pricing_feat3','pricing_feat4','pricing_feat5','pricing_feat6'] as $feat): ?>
                            <li class="flex items-center gap-2 text-sm text-on-surface-variant">
                                <span class="material-symbols-outlined text-primary text-base" style="font-variation-settings:'FILL' 1;">check_circle</span>
                                <?= esc(lang("Landing.{$feat}")) ?>
                            </li>
                            <?php endforeach ?>
                        </ul>
                    </div>
                    <a href="<?= esc($appUrl) ?>/register" class="block text-center w-full primary-gradient text-white py-3 rounded-xl font-bold text-sm shadow-lg hover:opacity-90 transition-all">
                        <?= esc(lang('Landing.yearly_cta')) ?>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Final CTA -->
    <section class="py-24 px-6">
        <div class="max-w-5xl mx-auto primary-gradient rounded-[2.5rem] p-12 md:p-24 text-center text-white relative overflow-hidden">
            <div class="absolute inset-0" style="background-image:radial-gradient(rgba(255,255,255,0.08) 1px, transparent 1px);background-size:22px 22px"></div>
            <div class="relative z-10">
                <h2 class="font-headline text-4xl md:text-6xl font-extrabold mb-8">
                    <?= esc(lang('Landing.cta_h2_line1')) ?><br/>
                    <?= esc(lang('Landing.cta_h2_line2')) ?>
                </h2>
                <a href="<?= esc($appUrl) ?>/register" class="inline-block bg-white text-primary px-10 py-5 rounded-2xl font-bold text-xl shadow-xl hover:bg-surface-container-lowest transition-all active:scale-95">
                    <?= esc(lang('Landing.cta_button')) ?>
                </a>
                <p class="mt-8 text-primary-fixed-dim text-sm"><?= esc(lang('Landing.cta_disclaimer')) ?></p>
            </div>
        </div>
    </section>

</main>

<!-- Footer -->
<footer class="bg-slate-50 dark:bg-slate-950 w-full py-12 border-t border-slate-200 dark:border-slate-800">
    <div class="max-w-7xl mx-auto px-6 grid grid-cols-2 md:grid-cols-4 gap-8">
        <div class="col-span-2 md:col-span-1">
            <div class="text-lg font-bold text-slate-900 dark:text-white font-headline mb-4"><?= esc(lang('Landing.nav_logo')) ?></div>
            <p class="text-slate-500 dark:text-slate-400 text-sm leading-relaxed"><?= esc(lang('Landing.footer_desc')) ?></p>
        </div>
        <div>
            <h4 class="font-bold text-slate-900 dark:text-white mb-4 font-body text-sm uppercase tracking-wider"><?= esc(lang('Landing.footer_product')) ?></h4>
            <ul class="space-y-3">
                <li><a href="#methodology" class="text-slate-500 dark:text-slate-400 hover:text-indigo-500 underline underline-offset-4 text-sm"><?= esc(lang('Landing.footer_methodology')) ?></a></li>
                <li><a href="#features" class="text-slate-500 dark:text-slate-400 hover:text-indigo-500 underline underline-offset-4 text-sm"><?= esc(lang('Landing.footer_features')) ?></a></li>
                <li><a href="#" class="text-slate-500 dark:text-slate-400 hover:text-indigo-500 underline underline-offset-4 text-sm"><?= esc(lang('Landing.footer_api')) ?></a></li>
            </ul>
        </div>
        <div>
            <h4 class="font-bold text-slate-900 dark:text-white mb-4 font-body text-sm uppercase tracking-wider"><?= esc(lang('Landing.footer_help')) ?></h4>
            <ul class="space-y-3">
                <li><a href="#" class="text-slate-500 dark:text-slate-400 hover:text-indigo-500 underline underline-offset-4 text-sm"><?= esc(lang('Landing.footer_help_center')) ?></a></li>
                <li><a href="#" class="text-slate-500 dark:text-slate-400 hover:text-indigo-500 underline underline-offset-4 text-sm"><?= esc(lang('Landing.footer_contact')) ?></a></li>
            </ul>
        </div>
        <div>
            <h4 class="font-bold text-slate-900 dark:text-white mb-4 font-body text-sm uppercase tracking-wider"><?= esc(lang('Landing.footer_legal')) ?></h4>
            <ul class="space-y-3">
                <li><a href="#" class="text-slate-500 dark:text-slate-400 hover:text-indigo-500 underline underline-offset-4 text-sm"><?= esc(lang('Landing.footer_privacy')) ?></a></li>
                <li><a href="#" class="text-slate-500 dark:text-slate-400 hover:text-indigo-500 underline underline-offset-4 text-sm"><?= esc(lang('Landing.footer_terms')) ?></a></li>
            </ul>
        </div>
    </div>
    <div class="max-w-7xl mx-auto px-6 mt-12 pt-8 border-t border-slate-200 dark:border-slate-800 flex flex-col md:flex-row justify-between items-center gap-4">
        <p class="text-slate-500 dark:text-slate-400 text-sm"><?= esc(lang('Landing.footer_copyright')) ?></p>
        <div class="flex gap-6">
            <span class="material-symbols-outlined text-slate-400 hover:text-indigo-500 cursor-pointer">share</span>
            <span class="material-symbols-outlined text-slate-400 hover:text-indigo-500 cursor-pointer">public</span>
            <span class="material-symbols-outlined text-slate-400 hover:text-indigo-500 cursor-pointer">mail</span>
        </div>
    </div>
</footer>

<script>
(function () {
    const SECTIONS = ['methodology', 'features', 'pricing'];
    const NAV_HEIGHT = 88; // h-20 (80px) + small buffer

    const links = {};
    SECTIONS.forEach(function (id) {
        links[id] = document.querySelector('[data-section="' + id + '"]');
    });

    function getActiveSection() {
        var scrollY = window.scrollY + NAV_HEIGHT;
        var active = null;
        SECTIONS.forEach(function (id) {
            var el = document.getElementById(id);
            if (el && el.offsetTop <= scrollY) {
                active = id;
            }
        });
        return active;
    }

    function update() {
        var active = getActiveSection();
        SECTIONS.forEach(function (id) {
            var link = links[id];
            if (!link) return;
            if (id === active) {
                link.classList.add('is-active');
            } else {
                link.classList.remove('is-active');
            }
        });
    }

    window.addEventListener('scroll', update, { passive: true });
    update();
})();
</script>

</body>
</html>
