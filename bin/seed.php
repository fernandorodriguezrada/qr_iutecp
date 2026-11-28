<?php

require_once __DIR__ . '/../includes/config.php';

echo "=== INICIANDO POBLADO DE DATOS (5TO CUATRIMESTRE) ===\n\n";

try {
    $pdo->beginTransaction();

    echo "1. Limpiando usuarios 'alumno' (id 2) y 'profesor' (id 3)...\n";

    $cursos_duplicados = [56, 57, 58, 59];
    $in_duplicados = implode(',', $cursos_duplicados);

    $pdo->exec("
        DELETE a FROM asistencias a
        JOIN inscripciones i ON a.inscripcion_id = i.id
        WHERE i.estudiante_id = 2 OR i.curso_id IN ($in_duplicados)
    ");

    $pdo->exec("
        DELETE FROM inscripciones 
        WHERE estudiante_id = 2 OR curso_id IN ($in_duplicados)
    ");

    $pdo->exec("
        DELETE FROM sesiones_qr 
        WHERE profesor_id = 3 OR curso_id IN ($in_duplicados)
    ");

    $pdo->exec("DELETE FROM configuracion_profesor WHERE profesor_id = 3");

    $pdo->exec("DELETE FROM cursos WHERE id IN ($in_duplicados)");

    $pdo->exec("DELETE FROM auditoria WHERE usuario_id IN (2, 3)");

    $pdo->exec("DELETE FROM usuarios WHERE id IN (2, 3)");

    echo "   -> Usuarios 'alumno' y 'profesor' y cursos duplicados eliminados con éxito.\n";

    echo "2. Limpiando estudiantes que no continúan en 5to cuatrimestre (ids 22 a 33)...\n";
    $pdo->exec("
        DELETE a FROM asistencias a
        JOIN inscripciones i ON a.inscripcion_id = i.id
        WHERE i.estudiante_id >= 22
    ");
    $pdo->exec("DELETE FROM inscripciones WHERE estudiante_id >= 22");
    $pdo->exec("DELETE FROM auditoria WHERE usuario_id >= 22");
    $pdo->exec("DELETE FROM usuarios WHERE id >= 22");
    echo "   -> Estudiantes excedentes eliminados.\n";

    echo "3. Configurando a Fernando Rodríguez y sus 8 compañeros de clase...\n";

    $estudiantes = [
        ['id' => 4,  'cedula' => 'V31853086', 'nombre' => 'Fernando Rodríguez Rada', 'email' => 'fernando.rodriguez@iutecp.edu.ve'],
        ['id' => 14, 'cedula' => 'V30100101', 'nombre' => 'Miguel Vanegas',          'email' => 'miguel.vanegas@iutecp.edu.ve'],
        ['id' => 15, 'cedula' => 'V30100102', 'nombre' => 'Luca Pedrique',           'email' => 'luca.pedrique@iutecp.edu.ve'],
        ['id' => 16, 'cedula' => 'V30100103', 'nombre' => 'Carlos Mendoza',          'email' => 'carlos.mendoza@iutecp.edu.ve'],
        ['id' => 17, 'cedula' => 'V30100104', 'nombre' => 'Andrea Castillo',         'email' => 'andrea.castillo@iutecp.edu.ve'],
        ['id' => 18, 'cedula' => 'V30100105', 'nombre' => 'Gabriel Morales',         'email' => 'gabriel.morales@iutecp.edu.ve'],
        ['id' => 19, 'cedula' => 'V30100106', 'nombre' => 'Valeria Blanco',          'email' => 'valeria.blanco@iutecp.edu.ve'],
        ['id' => 20, 'cedula' => 'V30100107', 'nombre' => 'Daniel Rivas',            'email' => 'daniel.rivas@iutecp.edu.ve'],
        ['id' => 21, 'cedula' => 'V30100108', 'nombre' => 'Sofía Paredes',           'email' => 'sofia.paredes@iutecp.edu.ve'],
    ];

    $hash_std = password_hash('12345678', PASSWORD_DEFAULT);

    foreach ($estudiantes as $est) {
        $stmt_check = $pdo->prepare("SELECT id FROM usuarios WHERE id = ?");
        $stmt_check->execute([$est['id']]);
        if ($stmt_check->fetch()) {
            $pdo->prepare("
                UPDATE usuarios 
                SET cedula = ?, nombre_completo = ?, email = ?, carrera_id = 4, rol = 'estudiante', activo = 1 
                WHERE id = ?
            ")->execute([$est['cedula'], $est['nombre'], $est['email'], $est['id']]);
        } else {
            $pdo->prepare("
                INSERT INTO usuarios (id, cedula, username, nombre_completo, email, carrera_id, rol, password_hash, password_temporal, activo)
                VALUES (?, ?, ?, ?, ?, 4, 'estudiante', ?, 0, 1)
            ")->execute([$est['id'], $est['cedula'], preg_replace('/[^0-9]/', '', $est['cedula']), $est['nombre'], $est['email'], $hash_std]);
        }
    }
    echo "   -> 9 estudiantes activos configurados.\n";

    echo "4. Verificando las 8 materias de Trayecto 5 Sección 1D1...\n";
    $materias_t5 = [
        ['id' => 48, 'codigo' => 'PPR1543', 'nombre' => 'PLANIFICACIÓN DE PROYECTO',           'profesor_id' => 6,  'horario' => 'Lunes 07:45 - 10:15',                          'aula' => 'A3'],
        ['id' => 49, 'codigo' => 'INE1532', 'nombre' => 'INTELIGENCIA DE NEGOCIO',             'profesor_id' => 7,  'horario' => 'Lunes 10:15 - 11:45',                          'aula' => 'A5'],
        ['id' => 50, 'codigo' => 'ETI1522', 'nombre' => 'INFORMÁTICA Y ÉTICA',                 'profesor_id' => 8,  'horario' => 'Martes 07:00 - 08:30',                         'aula' => 'A12'],
        ['id' => 51, 'codigo' => 'PDA1542', 'nombre' => 'PROCESAMIENTO DATOS',                 'profesor_id' => 9,  'horario' => 'Martes 08:45 - 10:15',                         'aula' => 'L1'],
        ['id' => 52, 'codigo' => 'PRO1554', 'nombre' => 'PROGRAMACIÓN IV',                     'profesor_id' => 10, 'horario' => 'Jueves 07:00 - 08:30 / Viernes 08:45 - 10:15', 'aula' => 'L2'],
        ['id' => 53, 'codigo' => 'IOP1543', 'nombre' => 'INVESTIGACIÓN DE OPERACIONES',        'profesor_id' => 11, 'horario' => 'Jueves 08:45 - 10:15',                         'aula' => 'A4'],
        ['id' => 54, 'codigo' => 'RED1532', 'nombre' => 'REDES II',                            'profesor_id' => 12, 'horario' => 'Viernes 07:00 - 08:30',                        'aula' => 'A14'],
        ['id' => 55, 'codigo' => 'ASC1532', 'nombre' => 'AUDITORIA DE SISTEMAS COMPUTARIZADO', 'profesor_id' => 13, 'horario' => 'Viernes 10:15 - 11:45',                        'aula' => 'A11'],
    ];

    foreach ($materias_t5 as $mat) {
        $pdo->prepare("
            UPDATE cursos 
            SET seccion = '1D1', trayecto = 5, profesor_id = ?, horario = ?, aula = ?, activo = 1 
            WHERE id = ?
        ")->execute([$mat['profesor_id'], $mat['horario'], $mat['aula'], $mat['id']]);
    }
    echo "   -> 8 materias y sus profesores verificados.\n";

    echo "5. Inscribiendo a los 9 estudiantes en las 8 materias (2026-III)...\n";
    $inscripciones_map = [];

    foreach ($estudiantes as $est) {
        foreach ($materias_t5 as $mat) {
            $stmt = $pdo->prepare("SELECT id FROM inscripciones WHERE estudiante_id = ? AND curso_id = ? AND periodo = '2026-III'");
            $stmt->execute([$est['id'], $mat['id']]);
            $ins_id = $stmt->fetchColumn();
            if (!$ins_id) {
                $ins_stmt = $pdo->prepare("INSERT INTO inscripciones (estudiante_id, curso_id, periodo) VALUES (?, ?, '2026-III')");
                $ins_stmt->execute([$est['id'], $mat['id']]);
                $ins_id = (int)$pdo->lastInsertId();
            }
            $inscripciones_map[$est['id']][$mat['id']] = (int)$ins_id;
        }
    }
    echo "   -> Inscripciones de período 2026-III listas (" . (count($estudiantes) * count($materias_t5)) . " inscripciones).\n";

    echo "6. Generando asistencias de Semanas 1 a 10...\n";

    $curso_ids_list = implode(',', array_column($materias_t5, 'id'));
    $pdo->exec("
        DELETE a FROM asistencias a
        JOIN inscripciones i ON a.inscripcion_id = i.id
        WHERE i.curso_id IN ($curso_ids_list) AND i.periodo = '2026-III'
    ");
    $pdo->exec("
        DELETE FROM sesiones_qr 
        WHERE curso_id IN ($curso_ids_list) AND semana BETWEEN 1 AND 10
    ");

    $sesiones_semanales = [
        [
            'curso_id' => 48,
            'profesor_id' => 6,
            'dia_offset' => 0,
            'bloque' => 'Lunes 07:45 - 10:15',
            'hora_ini' => '07:45:00',
            'hora_fin' => '10:15:00',
            'es_temprana' => true
        ],
        [
            'curso_id' => 49,
            'profesor_id' => 7,
            'dia_offset' => 0,
            'bloque' => 'Lunes 10:15 - 11:45',
            'hora_ini' => '10:15:00',
            'hora_fin' => '11:45:00',
            'es_temprana' => false
        ],
        [
            'curso_id' => 50,
            'profesor_id' => 8,
            'dia_offset' => 1,
            'bloque' => 'Martes 07:00 - 08:30',
            'hora_ini' => '07:00:00',
            'hora_fin' => '08:30:00',
            'es_temprana' => true
        ],
        [
            'curso_id' => 51,
            'profesor_id' => 9,
            'dia_offset' => 1,
            'bloque' => 'Martes 08:45 - 10:15',
            'hora_ini' => '08:45:00',
            'hora_fin' => '10:15:00',
            'es_temprana' => false
        ],
        [
            'curso_id' => 52,
            'profesor_id' => 10,
            'dia_offset' => 3,
            'bloque' => 'Jueves 07:00 - 08:30',
            'hora_ini' => '07:00:00',
            'hora_fin' => '08:30:00',
            'es_temprana' => true
        ],
        [
            'curso_id' => 53,
            'profesor_id' => 11,
            'dia_offset' => 3,
            'bloque' => 'Jueves 08:45 - 10:15',
            'hora_ini' => '08:45:00',
            'hora_fin' => '10:15:00',
            'es_temprana' => false
        ],
        [
            'curso_id' => 54,
            'profesor_id' => 12,
            'dia_offset' => 4,
            'bloque' => 'Viernes 07:00 - 08:30',
            'hora_ini' => '07:00:00',
            'hora_fin' => '08:30:00',
            'es_temprana' => true
        ],
        [
            'curso_id' => 52,
            'profesor_id' => 10,
            'dia_offset' => 4,
            'bloque' => 'Viernes 08:45 - 10:15',
            'hora_ini' => '08:45:00',
            'hora_fin' => '10:15:00',
            'es_temprana' => false
        ],
        [
            'curso_id' => 55,
            'profesor_id' => 13,
            'dia_offset' => 4,
            'bloque' => 'Viernes 10:15 - 11:45',
            'hora_ini' => '10:15:00',
            'hora_fin' => '11:45:00',
            'es_temprana' => false
        ],
    ];

    $fecha_base_lunes = '2026-09-07';

    $stmt_asist = $pdo->prepare("
        INSERT INTO asistencias (inscripcion_id, semana, fecha, bloque_horario, hora_escaneo, estado, justificacion, qr_code, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt_qr = $pdo->prepare("
        INSERT INTO sesiones_qr (curso_id, profesor_id, codigo_qr, fecha, hora_inicio, hora_tolerancia, tolerancia_minutos, hora_expiracion, semana, bloque_horario, activo, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 10, ?, ?, ?, 0, ?)
    ");

    $total_asistencias_insertadas = 0;

    for ($sem = 1; $sem <= 10; $sem++) {
        $lunes_offset_dias = ($sem - 1) * 7;
        $fecha_lunes_dt = new DateTime($fecha_base_lunes);
        $fecha_lunes_dt->modify("+{$lunes_offset_dias} days");

        foreach ($sesiones_semanales as $s_idx => $ses) {
            $fecha_sesion_dt = clone $fecha_lunes_dt;
            $fecha_sesion_dt->modify("+{$ses['dia_offset']} days");
            $fecha_sesion = $fecha_sesion_dt->format('Y-m-d');

            $codigo_qr = 'QR_S' . $sem . '_C' . $ses['curso_id'] . '_' . md5($fecha_sesion . $ses['hora_ini']);
            $hora_inicio = $ses['hora_ini'];
            $hora_tolerancia = date('H:i:s', strtotime($hora_inicio) + 600);
            $hora_expiracion = $ses['hora_fin'];
            $timestamp_sesion = $fecha_sesion . ' ' . $hora_inicio;

            $stmt_qr->execute([
                $ses['curso_id'],
                $ses['profesor_id'],
                $codigo_qr,
                $fecha_sesion,
                $hora_inicio,
                $hora_tolerancia,
                $hora_expiracion,
                $sem,
                $ses['bloque'],
                $timestamp_sesion
            ]);

            foreach ($estudiantes as $est) {
                $ins_id = $inscripciones_map[$est['id']][$ses['curso_id']];
                $estado = 'presente';
                $justificacion = null;
                $hora_escaneo = null;

                if ($est['id'] === 4) {
                    if ($sem === 3 && $ses['curso_id'] === 50) {
                        $estado = 'ausente';
                        $hora_escaneo = null;
                    } elseif ($sem === 7 && $ses['curso_id'] === 54) {
                        $estado = 'justificada';
                        $justificacion = 'Constancia médica validada por Coordinación';
                        $hora_escaneo = null;
                    } elseif ($sem === 2 && $ses['es_temprana']) {
                        $estado = 'tarde';
                        $minutos_retraso = rand(4, 8);
                        $hora_escaneo = date('H:i:s', strtotime($hora_inicio) + (60 * $minutos_retraso));
                    } elseif ($sem === 6 && $ses['curso_id'] === 48) {
                        $estado = 'tarde';
                        $minutos_retraso = rand(5, 9);
                        $hora_escaneo = date('H:i:s', strtotime($hora_inicio) + (60 * $minutos_retraso));
                    } else {
                        $estado = 'presente';
                        $minutos_presente = rand(1, 3);
                        $hora_escaneo = date('H:i:s', strtotime($hora_inicio) + (60 * $minutos_presente));
                    }
                } else {
                    $rand_num = rand(1, 100);
                    if ($rand_num <= 85) {
                        $estado = 'presente';
                        $hora_escaneo = date('H:i:s', strtotime($hora_inicio) + (60 * rand(1, 4)));
                    } elseif ($rand_num <= 93) {
                        $estado = 'tarde';
                        $hora_escaneo = date('H:i:s', strtotime($hora_inicio) + (60 * rand(5, 9)));
                    } elseif ($rand_num <= 98) {
                        $estado = 'ausente';
                        $hora_escaneo = null;
                    } else {
                        $estado = 'justificada';
                        $justificacion = 'Motivo de salud / permiso institucional';
                        $hora_escaneo = null;
                    }
                }

                $stmt_asist->execute([
                    $ins_id,
                    $sem,
                    $fecha_sesion,
                    $ses['bloque'],
                    $hora_escaneo,
                    $estado,
                    $justificacion,
                    ($estado === 'presente' || $estado === 'tarde') ? $codigo_qr : null,
                    $timestamp_sesion
                ]);

                $total_asistencias_insertadas++;
            }
        }
    }

    echo "   -> Total asistencias insertadas: $total_asistencias_insertadas\n";

    $pdo->commit();
    echo "\n=== PROCESO COMPLETADO EXITOSAMENTE ===\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "\nERROR: " . $e->getMessage() . "\n";
    exit(1);
}
