<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\Course;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\UatFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** #559: todas las páginas usan el mismo encabezado (x-ui.page-header) y tienen un solo h1. */
class PageHeaderConsistencyTest extends TestCase
{
    use RefreshDatabase;

    /** Pantallas con un encabezado propio (bloque de acciones especial): se revisan a mano. */
    private const CUSTOM_HEADERS = ['dashboard.blade.php', 'teachers/calendar.blade.php', 'teachers/show.blade.php'];

    public function test_views_do_not_hand_build_page_headers(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            $relative = str_replace(resource_path('views').'/', '', $file->getPathname());
            if (! str_ends_with($relative, '.blade.php') || in_array($relative, self::CUSTOM_HEADERS, true) || str_starts_with($relative, 'components/')) {
                continue;
            }
            if (preg_match('/<div class="module-head[^"]*">\s*<div>\s*<h1/', file_get_contents($file->getPathname()))) {
                $offenders[] = $relative;
            }
        }

        $this->assertSame([], $offenders, 'Usar <x-ui.page-header> en lugar de module-head a mano');
    }

    public function test_admin_pages_have_exactly_one_h1(): void
    {
        $this->seed(UatFixtureSeeder::class);
        $master = User::factory()->create(['role' => 'admin', 'campus_id' => Campus::query()->value('id'), 'is_master' => true]);

        $uris = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('GET', $route->methods(), true)
                && in_array('role:admin', $route->gatherMiddleware(), true)
                && ! str_contains($route->uri(), '{')
                && ! preg_match('/export|download|search|api\//', $route->uri()))
            ->map(fn ($route) => '/'.$route->uri())
            ->values();

        $course = Course::query()->firstOrFail();
        $uris = $uris->merge([
            "/courses/{$course->id}", "/courses/{$course->id}/edit",
            '/students/'.Student::query()->value('id'), '/teachers/'.Teacher::query()->value('id'),
        ]);

        $this->assertGreaterThan(30, $uris->count());
        foreach ($uris as $uri) {
            $response = $this->actingAs($master)->get($uri);
            if (! $response->isOk()) {
                continue;
            }
            $this->assertSame(1, substr_count($response->getContent(), '<h1'), "{$uri} debe tener un solo h1");
        }
    }
}
