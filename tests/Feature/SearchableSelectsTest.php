<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\Course;
use App\Models\User;
use Database\Seeders\UatFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** #558: los selectores de curso, grupo y profesor de formularios y filtros permiten buscar. */
class SearchableSelectsTest extends TestCase
{
    use RefreshDatabase;

    private function master(): User
    {
        $this->seed(UatFixtureSeeder::class);

        return User::factory()->create(['role' => 'admin', 'campus_id' => Campus::query()->value('id'), 'is_master' => true]);
    }

    /** Devuelve la etiqueta <select ...> del campo, o null si la página no lo tiene. */
    private function selectTag(string $html, string $name): ?string
    {
        return preg_match('/<select\b[^>]*\bname="'.preg_quote($name, '/').'"[^>]*>/', $html, $match) ? $match[0] : null;
    }

    public static function pages(): array
    {
        return [
            'cursos: filtro de profesor' => ['courses.index', [], ['teacher_id']],
            'cursos: crear' => ['courses.create', [], ['teacher_id']],
            'grupos: filtros' => ['groups.index', [], ['course_id', 'teacher_id']],
            'grupos: crear' => ['groups.create', [], ['course_id', 'teacher_id']],
            'clases: filtro' => ['sessions.index', [], ['group_id']],
            'clases: crear' => ['sessions.create', [], ['group_id']],
            'inscripciones: filtro' => ['enrollments.index', [], ['group_id']],
            'reporte de asistencia' => ['reports.attendance', [], ['group_id']],
            'recuperativas: bloques' => ['makeups.index', [], ['teacher_id']],
        ];
    }

    #[DataProvider('pages')]
    public function test_selects_are_searchable(string $route, array $params, array $names): void
    {
        $html = $this->actingAs($this->master())->get(route($route, $params))->assertOk()->getContent();

        foreach ($names as $name) {
            $tag = $this->selectTag($html, $name);
            $this->assertNotNull($tag, "{$route}: falta el select {$name}");
            $this->assertStringContainsString('data-searchable', $tag, "{$route}: {$name} sin búsqueda");
            $this->assertStringContainsString('data-search-placeholder=', $tag);
        }
    }

    public function test_course_edit_teacher_is_searchable(): void
    {
        $master = $this->master();
        $course = Course::query()->firstOrFail();

        $edit = $this->actingAs($master)->get(route('courses.edit', $course))->assertOk()->getContent();
        $this->assertStringContainsString('data-searchable', (string) $this->selectTag($edit, 'teacher_id'));
    }

    public function test_filters_without_visible_label_keep_an_accessible_name(): void
    {
        $master = $this->master();

        foreach (['groups.index' => ['course_id', 'teacher_id'], 'sessions.index' => ['group_id'], 'enrollments.index' => ['group_id'], 'courses.index' => ['teacher_id']] as $route => $names) {
            $html = $this->actingAs($master)->get(route($route))->getContent();
            foreach ($names as $name) {
                $this->assertStringContainsString('aria-label=', (string) $this->selectTag($html, $name), "{$route}: {$name} sin nombre accesible");
            }
        }
    }

    public function test_searchable_filter_still_filters_by_value(): void
    {
        $master = $this->master();
        $course = Course::query()->whereNotNull('teacher_id')->firstOrFail();

        $this->actingAs($master)->get(route('courses.index', ['teacher_id' => $course->teacher_id]))
            ->assertOk()
            ->assertSee($course->name)
            ->assertSee('value="'.$course->teacher_id.'" selected', false);
    }

    /** Pantallas que solo se ven con datos concretos (alumno con inasistencias, curso con siguiente nivel). */
    public function test_conditional_views_mark_teacher_select(): void
    {
        foreach (['students/makeup-create', 'makeups/partials/session-fields', 'courses/next-level'] as $view) {
            $this->assertMatchesRegularExpression('/name="teacher_id" data-searchable/', file_get_contents(resource_path("views/{$view}.blade.php")), $view);
        }
    }
}
