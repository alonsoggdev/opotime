<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DevTopicsSeeder extends Seeder
{
    public function run(): void
    {
        if (ENVIRONMENT === 'production') {
            return;
        }

        $adminUser = $this->db->table('users')
            ->join('roles', 'roles.id = users.role_id')
            ->where('roles.name', 'admin')
            ->get()
            ->getRowArray();

        if ($adminUser === null) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        $process = $this->db->table('processes')
            ->where('user_id', $adminUser['id'])
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if ($process === null) {
            $this->db->table('processes')->insert([
                'user_id'    => $adminUser['id'],
                'name'       => 'Auxiliar Administrativo del Estado (Dev)',
                'is_active'  => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $processId = (int) $this->db->insertID();
        } else {
            $processId = (int) $process['id'];
        }

        $exam = $this->db->table('exams')
            ->where('process_id', $processId)
            ->orderBy('position', 'ASC')
            ->get()
            ->getRowArray();

        if ($exam === null) {
            $this->db->table('exams')->insert([
                'process_id'  => $processId,
                'name'        => 'Prueba de desarrollo',
                'type'        => 'desarrollo',
                'position'    => 1,
                'description' => 'Prueba de ejemplo para desarrollo',
                'exam_date'   => '2027-10-15',
                'is_active'   => 1,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $examId = (int) $this->db->insertID();
        } else {
            $examId = (int) $exam['id'];
        }

        $topics = [
            // Derecho Constitucional
            ['title' => 'La Constitución Española de 1978: estructura y contenido', 'category' => 'Derecho Constitucional', 'topic_number' => 1],
            ['title' => 'Los derechos fundamentales y libertades públicas', 'category' => 'Derecho Constitucional', 'topic_number' => 2],
            ['title' => 'La Corona: funciones y atribuciones', 'category' => 'Derecho Constitucional', 'topic_number' => 3],
            ['title' => 'Las Cortes Generales: el Congreso y el Senado', 'category' => 'Derecho Constitucional', 'topic_number' => 4],
            ['title' => 'El Gobierno y la Administración del Estado', 'category' => 'Derecho Constitucional', 'topic_number' => 5],
            ['title' => 'El Poder Judicial: organización y principios', 'category' => 'Derecho Constitucional', 'topic_number' => 6],
            ['title' => 'El Tribunal Constitucional', 'category' => 'Derecho Constitucional', 'topic_number' => 7],
            ['title' => 'El Defensor del Pueblo', 'category' => 'Derecho Constitucional', 'topic_number' => 8],
            ['title' => 'Los principios rectores de la política social y económica', 'category' => 'Derecho Constitucional', 'topic_number' => 9],
            ['title' => 'La reforma constitucional: procedimiento y límites', 'category' => 'Derecho Constitucional', 'topic_number' => 10],

            // Organización Territorial
            ['title' => 'El Estado de las Autonomías: organización y competencias', 'category' => 'Organización Territorial', 'topic_number' => 11],
            ['title' => 'Los Estatutos de Autonomía', 'category' => 'Organización Territorial', 'topic_number' => 12],
            ['title' => 'La Administración Local: municipios y provincias', 'category' => 'Organización Territorial', 'topic_number' => 13],
            ['title' => 'Las relaciones interadministrativas', 'category' => 'Organización Territorial', 'topic_number' => 14],
            ['title' => 'La financiación autonómica y local', 'category' => 'Organización Territorial', 'topic_number' => 15],

            // Derecho Administrativo
            ['title' => 'El acto administrativo: concepto, clases y elementos', 'category' => 'Derecho Administrativo', 'topic_number' => 16],
            ['title' => 'La eficacia y validez del acto administrativo', 'category' => 'Derecho Administrativo', 'topic_number' => 17],
            ['title' => 'El procedimiento administrativo común', 'category' => 'Derecho Administrativo', 'topic_number' => 18],
            ['title' => 'Los recursos administrativos', 'category' => 'Derecho Administrativo', 'topic_number' => 19],
            ['title' => 'La revisión de oficio de los actos administrativos', 'category' => 'Derecho Administrativo', 'topic_number' => 20],
            ['title' => 'El contrato administrativo: tipos y régimen jurídico', 'category' => 'Derecho Administrativo', 'topic_number' => 21],
            ['title' => 'La potestad reglamentaria', 'category' => 'Derecho Administrativo', 'topic_number' => 22],
            ['title' => 'La responsabilidad patrimonial de la Administración', 'category' => 'Derecho Administrativo', 'topic_number' => 23],
            ['title' => 'El silencio administrativo', 'category' => 'Derecho Administrativo', 'topic_number' => 24],
            ['title' => 'Las sanciones administrativas', 'category' => 'Derecho Administrativo', 'topic_number' => 25],
            ['title' => 'La expropiación forzosa', 'category' => 'Derecho Administrativo', 'topic_number' => 26],
            ['title' => 'Los bienes de dominio público y patrimoniales', 'category' => 'Derecho Administrativo', 'topic_number' => 27],
            ['title' => 'La jurisdicción contencioso-administrativa', 'category' => 'Derecho Administrativo', 'topic_number' => 28],

            // Función Pública
            ['title' => 'El personal al servicio de las Administraciones Públicas', 'category' => 'Función Pública', 'topic_number' => 29],
            ['title' => 'La selección del personal funcionario', 'category' => 'Función Pública', 'topic_number' => 30],
            ['title' => 'Derechos y deberes de los funcionarios públicos', 'category' => 'Función Pública', 'topic_number' => 31],
            ['title' => 'El régimen disciplinario de los funcionarios', 'category' => 'Función Pública', 'topic_number' => 32],
            ['title' => 'La provisión de puestos de trabajo en la Administración', 'category' => 'Función Pública', 'topic_number' => 33],
            ['title' => 'Las situaciones administrativas de los funcionarios', 'category' => 'Función Pública', 'topic_number' => 34],
            ['title' => 'La negociación colectiva en el empleo público', 'category' => 'Función Pública', 'topic_number' => 35],

            // Unión Europea
            ['title' => 'La Unión Europea: origen, evolución e instituciones', 'category' => 'Unión Europea', 'topic_number' => 36],
            ['title' => 'El Parlamento Europeo y el Consejo de la UE', 'category' => 'Unión Europea', 'topic_number' => 37],
            ['title' => 'La Comisión Europea y el Tribunal de Justicia de la UE', 'category' => 'Unión Europea', 'topic_number' => 38],
            ['title' => 'Las fuentes del Derecho de la Unión Europea', 'category' => 'Unión Europea', 'topic_number' => 39],
            ['title' => 'Las libertades fundamentales del mercado interior', 'category' => 'Unión Europea', 'topic_number' => 40],

            // Derecho Civil
            ['title' => 'Las fuentes del Derecho Civil español', 'category' => 'Derecho Civil', 'topic_number' => 41],
            ['title' => 'La persona física y la persona jurídica', 'category' => 'Derecho Civil', 'topic_number' => 42],
            ['title' => 'El negocio jurídico: elementos y vicios del consentimiento', 'category' => 'Derecho Civil', 'topic_number' => 43],
            ['title' => 'Los derechos reales: la propiedad y sus limitaciones', 'category' => 'Derecho Civil', 'topic_number' => 44],
            ['title' => 'El Registro de la Propiedad', 'category' => 'Derecho Civil', 'topic_number' => 45],
            ['title' => 'Los contratos civiles: compraventa, arrendamiento y otros', 'category' => 'Derecho Civil', 'topic_number' => 46],
            ['title' => 'La responsabilidad civil extracontractual', 'category' => 'Derecho Civil', 'topic_number' => 47],

            // Derecho Penal
            ['title' => 'Principios del Derecho Penal', 'category' => 'Derecho Penal', 'topic_number' => 48],
            ['title' => 'El delito: concepto, elementos y clasificación', 'category' => 'Derecho Penal', 'topic_number' => 49],
            ['title' => 'Las penas: clases y criterios de aplicación', 'category' => 'Derecho Penal', 'topic_number' => 50],
            ['title' => 'Los delitos contra la Administración Pública', 'category' => 'Derecho Penal', 'topic_number' => 51],
            ['title' => 'Los delitos informáticos y contra la intimidad', 'category' => 'Derecho Penal', 'topic_number' => 52],

            // Hacienda Pública
            ['title' => 'Los Presupuestos Generales del Estado', 'category' => 'Hacienda Pública', 'topic_number' => 53],
            ['title' => 'El sistema tributario español: impuestos directos e indirectos', 'category' => 'Hacienda Pública', 'topic_number' => 54],
            ['title' => 'El IRPF: hecho imponible, sujeto pasivo y liquidación', 'category' => 'Hacienda Pública', 'topic_number' => 55],
            ['title' => 'El IVA: funcionamiento y regímenes especiales', 'category' => 'Hacienda Pública', 'topic_number' => 56],
            ['title' => 'La deuda pública y el control del gasto', 'category' => 'Hacienda Pública', 'topic_number' => 57],

            // Transparencia y Protección de Datos
            ['title' => 'La Ley de Transparencia y el derecho de acceso a la información', 'category' => 'Transparencia y Protección de Datos', 'topic_number' => 58],
            ['title' => 'El Reglamento General de Protección de Datos (RGPD)', 'category' => 'Transparencia y Protección de Datos', 'topic_number' => 59],
            ['title' => 'La Ley Orgánica de Protección de Datos y Garantía de Derechos Digitales', 'category' => 'Transparencia y Protección de Datos', 'topic_number' => 60],
            ['title' => 'La Agencia Española de Protección de Datos', 'category' => 'Transparencia y Protección de Datos', 'topic_number' => 61],

            // Administración Electrónica
            ['title' => 'La administración electrónica: principios y régimen jurídico', 'category' => 'Administración Electrónica', 'topic_number' => 62],
            ['title' => 'La sede electrónica y el registro electrónico', 'category' => 'Administración Electrónica', 'topic_number' => 63],
            ['title' => 'La firma electrónica y los certificados digitales', 'category' => 'Administración Electrónica', 'topic_number' => 64],
            ['title' => 'La notificación electrónica y el punto de acceso general', 'category' => 'Administración Electrónica', 'topic_number' => 65],
            ['title' => 'La interoperabilidad entre Administraciones Públicas', 'category' => 'Administración Electrónica', 'topic_number' => 66],

            // Igualdad y Diversidad
            ['title' => 'La igualdad de trato y no discriminación en el empleo', 'category' => 'Igualdad y Diversidad', 'topic_number' => 67],
            ['title' => 'La Ley Orgánica de Igualdad entre hombres y mujeres', 'category' => 'Igualdad y Diversidad', 'topic_number' => 68],
            ['title' => 'La prevención del acoso laboral y sexual en la Administración', 'category' => 'Igualdad y Diversidad', 'topic_number' => 69],
            ['title' => 'Los planes de igualdad en las Administraciones Públicas', 'category' => 'Igualdad y Diversidad', 'topic_number' => 70],
        ];

        foreach ($topics as $topic) {
            $existing = $this->db->table('topics')
                ->where('topic_number', $topic['topic_number'])
                ->get()
                ->getRowArray();

            if ($existing !== null) {
                continue;
            }

            $this->db->table('topics')->insert([
                'exam_id'      => $examId,
                'title'        => $topic['title'],
                'description'  => null,
                'topic_number' => $topic['topic_number'],
                'category'     => $topic['category'],
                'is_active'    => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);

            $topicId = (int) $this->db->insertID();

            $existingUserTopic = $this->db->table('user_topics')
                ->where('user_id', $adminUser['id'])
                ->where('topic_id', $topicId)
                ->get()
                ->getRowArray();

            if ($existingUserTopic !== null) {
                continue;
            }

            $this->db->table('user_topics')->insert([
                'user_id'         => $adminUser['id'],
                'topic_id'        => $topicId,
                'status'          => 'not_started',
                'study_count'     => 0,
                'last_studied_at' => null,
                'next_review_at'  => null,
                'ease_factor'     => '2.50',
                'interval_days'   => 1,
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
        }
    }
}
