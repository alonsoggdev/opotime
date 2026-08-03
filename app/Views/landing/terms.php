<!DOCTYPE html>
<html class="light" lang="<?= esc($locale) ?>">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Términos y Condiciones — OpoTime</title>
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
    <h1 class="font-headline text-4xl font-extrabold text-slate-900 mb-2">Términos y Condiciones</h1>
    <p class="text-sm text-slate-400 mb-12">Última actualización: mayo de 2026</p>

    <div class="prose">

        <h2>1. Aceptación de los términos</h2>
        <p>
            Al registrarte y utilizar OpoTime, aceptas los presentes Términos y Condiciones en su totalidad.
            Si no estás de acuerdo con alguna de las condiciones aquí establecidas, te rogamos que no uses la plataforma.
        </p>

        <h2>2. Descripción del servicio</h2>
        <p>
            OpoTime es una plataforma SaaS de preparación de oposiciones que ofrece herramientas para organizar
            el estudio, programar repasos mediante repetición espaciada y realizar simulacros de examen.
        </p>

        <h2>3. Registro y cuenta de usuario</h2>
        <p>
            Para acceder al servicio debes crear una cuenta con una dirección de correo electrónico válida y una
            contraseña. Eres responsable de mantener la confidencialidad de tus credenciales y de todas las
            actividades realizadas desde tu cuenta.
        </p>

        <h2>4. Período de prueba y suscripción</h2>
        <p>
            Los nuevos usuarios disponen de un período de prueba gratuito de 7 días con acceso completo a todas
            las funcionalidades. Transcurrido dicho período, el acceso queda condicionado a la contratación de
            una suscripción de pago.
        </p>
        <p>
            Los usuarios que se registren durante la fase beta (hasta el <?= esc($betaEndDate) ?>) tendrán derecho a
            un precio reducido permanente en los planes de suscripción, inferior al precio estándar vigente en
            el momento de la contratación.
        </p>

        <h2>5. Precios y facturación</h2>
        <p>
            Los precios de las suscripciones se muestran en la página de precios. OpoTime se reserva el derecho
            de modificar los precios con un preaviso mínimo de 30 días, sin que esto afecte al precio pactado
            para los usuarios beta según lo indicado en la cláusula anterior.
        </p>

        <h2>6. Cancelación y reembolsos</h2>
        <p>
            Puedes cancelar tu suscripción en cualquier momento desde la configuración de tu cuenta. La cancelación
            tendrá efecto al finalizar el período de facturación en curso. No se realizan reembolsos por períodos
            parciales, salvo lo que establezca la legislación de consumo aplicable.
        </p>

        <h2>7. Uso aceptable</h2>
        <p>Queda prohibido:</p>
        <ul>
            <li>Acceder a la plataforma de forma automatizada sin autorización expresa</li>
            <li>Compartir credenciales de acceso con terceros</li>
            <li>Intentar vulnerar la seguridad o integridad del servicio</li>
            <li>Utilizar el servicio para fines contrarios a la ley</li>
        </ul>

        <h2>8. Propiedad intelectual</h2>
        <p>
            Todo el contenido de OpoTime (diseño, código, textos, logotipos) es propiedad de OpoTime o de sus
            licenciantes y está protegido por la legislación de propiedad intelectual. El usuario recibe una
            licencia de uso personal, no exclusiva e intransferible para acceder al servicio.
        </p>

        <h2>9. Limitación de responsabilidad</h2>
        <p>
            OpoTime se proporciona «tal cual». No garantizamos que el servicio esté disponible de forma
            ininterrumpida ni que los resultados de preparación conduzcan a la superación de ningún proceso
            selectivo. En ningún caso nuestra responsabilidad superará el importe abonado por el usuario
            en los últimos 12 meses.
        </p>

        <h2>10. Modificaciones del servicio</h2>
        <p>
            OpoTime puede modificar, suspender o interrumpir cualquier aspecto del servicio en cualquier momento,
            notificándolo con la antelación razonable cuando las circunstancias lo permitan.
        </p>

        <h2>11. Legislación aplicable</h2>
        <p>
            Estos términos se rigen por la legislación española. Cualquier controversia se someterá a los
            juzgados y tribunales competentes según lo establecido en la normativa aplicable.
        </p>

        <h2>12. Contacto</h2>
        <p>
            Para cualquier consulta sobre estos términos, puedes escribirnos a
            <a href="mailto:legal@opotime.com" class="text-indigo-600 hover:underline">legal@opotime.com</a>.
        </p>

    </div>
</main>

<footer class="bg-slate-50 border-t border-slate-200">
    <div class="max-w-4xl mx-auto px-6 py-8 flex flex-col md:flex-row justify-between items-center gap-4">
        <p class="text-slate-500 text-sm">© 2026 OpoTime. Todos los derechos reservados.</p>
        <div class="flex gap-6">
            <a href="/<?= esc($locale) ?>/privacy" class="text-slate-500 hover:text-indigo-600 text-sm transition-colors">Política de Privacidad</a>
            <a href="/<?= esc($locale) ?>/terms" class="text-indigo-600 text-sm font-medium">Términos y Condiciones</a>
        </div>
    </div>
</footer>

</body>
</html>
