<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class FaqSeeder extends Seeder
{
    public function run(): void
    {
        if ($this->db->table('faqs')->countAllResults() > 0) {
            return;
        }

        $this->db->table('faqs')->insertBatch([
            [
                'question'      => '¿Cómo funciona la prueba gratuita?',
                'answer'        => "Al registrarte tienes 7 días de acceso completo a todas las funciones de la app sin necesidad de introducir ningún método de pago. Cuando el periodo de prueba termine, podrás elegir el plan que mejor se adapte a ti para continuar con tu preparación.",
                'display_order' => 1,
                'is_active'     => 1,
                'created_at'    => date('Y-m-d H:i:s'),
            ],
            [
                'question'      => '¿Puedo cambiar o cancelar mi plan en cualquier momento?',
                'answer'        => "Sí. Puedes cancelar tu suscripción cuando quieras. Todos tus temas, progreso y repasos se conservan siempre, independientemente del estado de tu suscripción, para que no pierdas nada de tu trabajo.",
                'display_order' => 2,
                'is_active'     => 1,
                'created_at'    => date('Y-m-d H:i:s'),
            ],
            [
                'question'      => '¿Qué es el repaso espaciado y cómo me ayuda a aprobar?',
                'answer'        => "OpoTime usa el algoritmo SuperMemo 2 (SM-2) para calcular cuándo necesitas repasar cada tema. Cuanto mejor te salga un tema, más tiempo pasa hasta el siguiente repaso. Así dedicas tu tiempo al contenido que realmente necesitas trabajar y reduces el tiempo de estudio total sin sacrificar la retención.",
                'display_order' => 3,
                'is_active'     => 1,
                'created_at'    => date('Y-m-d H:i:s'),
            ],
        ]);
    }
}
