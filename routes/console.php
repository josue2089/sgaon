<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Las horas son de Caracas: la app corre en America/Caracas (#368).
// Respaldo diario de la base, antes de los procesos de la mañana; guarda 14 días. #544
Schedule::command('db:backup')->dailyAt('03:30')->withoutOverlapping();
// Cierra la inscripción anterior de quienes ya pasaron de nivel, antes de alertas y reportes. #657
Schedule::command('enrollments:complete-finished')->dailyAt('04:30')->withoutOverlapping();
Schedule::command('generate:alerts')->dailyAt('06:00');
Schedule::command('finance:reconcile-charges')->dailyAt('05:50');
Schedule::command('levels:send-renewal-reminders')->dailyAt('06:20');
Schedule::command('finance:send-payment-reminders')->dailyAt('07:00');
Schedule::command('bcv:sync-rates')->dailyAt('05:40');
Schedule::command('finance:generate-extracurricular-charges')->dailyAt('06:05');
// Resumen diario de pendientes para cada admin, a las 7:00. #346
Schedule::command('admins:send-daily-pending')->dailyAt('07:00');
// Resumen diario de cada profesor (clases de hoy, asistencias pendientes y recuperativas), a las 7:00. #446
Schedule::command('teachers:send-daily-summary')->dailyAt('07:00');

// #634: después de los envíos de las 07:00 y sus reintentos.
Schedule::command('system:check-queue-health')->dailyAt('08:00');

// #635: limpieza de registros viejos de la cola (trabajos fallidos y correos ya enviados tras una pausa).
Schedule::command('queue:prune-failed', ['--hours' => 720])->dailyAt('04:10');
Schedule::command('model:prune', ['--model' => [\App\Models\HeldMail::class]])->dailyAt('04:15');
