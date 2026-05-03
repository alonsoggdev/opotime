<!DOCTYPE html>
<html class="light" lang="<?= esc($locale) ?>">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Política de Privacidad — OpoTime</title>
    <link rel="icon" type="image/svg+xml" href="/assets/front/img/logo-clean.svg" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet" />
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f9f9fa; color: #1a1c1d; }
        .font-headline { font-family: 'Manrope', sans-serif; }
        .prose h2 { font-family: 'Manrope', sans-serif; font-weight: 700; font-size: 1.25rem; color: #1a1c1d; margin-top: 2.5rem; margin-bottom: 0.75rem; }
        .prose p, .prose li { font-size: 0.9375rem; color: #464554; line-height: 1.75; }
        .prose ul { list-style: disc; padding-left: 1.5rem; margin-top: 0.5rem; }
        .prose li { margin-bottom: 0.25rem; }
    </style>
</head>
<body class="min-h-screen flex flex-col">

<nav class="w-full bg-white border-b border-slate-200">
    <div class="max-w-4xl mx-auto px-6 h-16 flex items-center justify-between">
        <a href="/<?= esc($locale) ?>">
            <img src="/assets/front/img/logo-lettering.svg" alt="OpoTime" class="h-7 w-auto" />
        </a>
        <a href="/<?= esc($locale) ?>" class="text-sm text-slate-500 hover:text-indigo-600 transition-colors">← Volver</a>
    </div>
</nav>

<main class="flex-1 max-w-4xl mx-auto w-full px-6 py-16">
    <h1 class="font-headline text-4xl font-extrabold text-slate-900 mb-2">Política de Privacidad</h1>
    <p class="text-sm text-slate-400 mb-12">Última actualización: mayo de 2026</p>

    <div class="prose">

        <h2>1. Responsable del tratamiento</h2>
        <p>
            OpoTime es el responsable del tratamiento de los datos personales recogidos a través de esta plataforma.
            Para cualquier consulta relacionada con la privacidad, puedes contactarnos en
            <a href="mailto:privacidad@opotime.com" class="text-indigo-600 hover:underline">privacidad@opotime.com</a>.
        </p>

        <h2>2. Datos que recopilamos</h2>
        <p>Recopilamos los siguientes datos cuando utilizas OpoTime:</p>
        <ul>
            <li>Dirección de correo electrónico (al registrarte)</li>
            <li>Contraseña cifrada</li>
            <li>Datos de uso de la plataforma (temas estudiados, simulacros, sesiones de estudio)</li>
            <li>Datos de suscripción y facturación</li>
            <li>Registros técnicos de acceso (dirección IP, navegador, fecha y hora)</li>
        </ul>

        <h2>3. Finalidad del tratamiento</h2>
        <p>Utilizamos tus datos para:</p>
        <ul>
            <li>Prestar el servicio de preparación de oposiciones</li>
            <li>Gestionar tu cuenta y suscripción</li>
            <li>Enviarte comunicaciones relacionadas con el servicio</li>
            <li>Mejorar la plataforma y detectar errores técnicos</li>
            <li>Cumplir con obligaciones legales</li>
        </ul>

        <h2>4. Base legal</h2>
        <p>
            El tratamiento de tus datos se basa en la ejecución del contrato (prestación del servicio),
            el consentimiento que otorgas al registrarte y el interés legítimo en el correcto funcionamiento
            de la plataforma.
        </p>

        <h2>5. Conservación de datos</h2>
        <p>
            Conservamos tus datos mientras tu cuenta esté activa. Si eliminas tu cuenta, suprimiremos
            tus datos personales en un plazo de 30 días, salvo que la legislación nos obligue a conservarlos
            durante un período mayor.
        </p>

        <h2>6. Cesión de datos a terceros</h2>
        <p>
            No cedemos tus datos personales a terceros salvo cuando sea necesario para la prestación del
            servicio (por ejemplo, pasarela de pago) o cuando lo exija la ley. En todo caso, los terceros
            que traten datos en nuestro nombre actúan como encargados del tratamiento bajo acuerdo contractual.
        </p>

        <h2>7. Tus derechos</h2>
        <p>Tienes derecho a:</p>
        <ul>
            <li>Acceder a tus datos personales</li>
            <li>Rectificarlos si son inexactos</li>
            <li>Solicitar su supresión</li>
            <li>Oponerte al tratamiento o solicitar su limitación</li>
            <li>Portabilidad de los datos</li>
        </ul>
        <p>
            Puedes ejercer estos derechos enviando un correo a
            <a href="mailto:privacidad@opotime.com" class="text-indigo-600 hover:underline">privacidad@opotime.com</a>.
            También tienes derecho a presentar una reclamación ante la Agencia Española de Protección de Datos (AEPD).
        </p>

        <h2>8. Cookies</h2>
        <p>
            OpoTime utiliza cookies técnicas estrictamente necesarias para el funcionamiento de la plataforma
            (gestión de sesión y autenticación). No utilizamos cookies de seguimiento ni publicidad.
        </p>

        <h2>9. Cambios en esta política</h2>
        <p>
            Podemos actualizar esta política en cualquier momento. Te notificaremos los cambios relevantes
            por correo electrónico o mediante un aviso en la plataforma.
        </p>

    </div>
</main>

<footer class="bg-slate-50 border-t border-slate-200">
    <div class="max-w-4xl mx-auto px-6 py-8 flex flex-col md:flex-row justify-between items-center gap-4">
        <p class="text-slate-500 text-sm">© 2026 OpoTime. Todos los derechos reservados.</p>
        <div class="flex gap-6">
            <a href="/<?= esc($locale) ?>/privacy" class="text-indigo-600 text-sm font-medium">Política de Privacidad</a>
            <a href="/<?= esc($locale) ?>/terms" class="text-slate-500 hover:text-indigo-600 text-sm transition-colors">Términos y Condiciones</a>
        </div>
    </div>
</footer>

</body>
</html>
