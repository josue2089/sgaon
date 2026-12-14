<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Representative;
use App\Services\RepresentativeMerger;
use App\Support\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** "Representantes por revisar" (solo master): resolver a mano los repetidos dudosos. #641 */
class RepresentativeReviewController extends Controller
{
    public function index(RepresentativeMerger $merger): View
    {
        $review = $merger->plan()['review'];
        $ids = collect($review)->pluck('ids')->flatten()->unique();
        $representatives = Representative::query()
            ->with(['campus', 'user', 'students' => fn ($query) => $query->orderBy('first_name')])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
        $lastLogins = AuditLog::query()
            ->where('action', 'auth.login')
            ->whereIn('user_id', $representatives->pluck('user_id')->filter())
            ->selectRaw('user_id, MAX(created_at) as last_login')
            ->groupBy('user_id')
            ->pluck('last_login', 'user_id');

        $groups = collect($review)->map(fn (array $item) => [
            'key' => $item['key'],
            'reason' => $item['reason'],
            'representatives' => collect($item['ids'])->map(fn (int $id) => $representatives->get($id))->filter()->values(),
        ])->filter(fn (array $group) => $group['representatives']->count() > 1)->values();

        return view('data_health.representatives', compact('groups', 'lastLogins'));
    }

    public function merge(Request $request, RepresentativeMerger $merger): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string'],
            'survivor_id' => ['required', 'integer'],
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);
        $group = $this->groupFor($merger, $data['key']);
        $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->push((int) $data['survivor_id'])->unique();

        if ($ids->diff($group)->isNotEmpty() || ! $group->contains((int) $data['survivor_id'])) {
            throw ValidationException::withMessages(['ids' => 'Las fichas elegidas no son de este grupo.']);
        }
        if ($ids->count() < 2) {
            throw ValidationException::withMessages(['ids' => 'Marca al menos otra ficha para unir con la que queda.']);
        }

        $cluster = Representative::query()->withCount('students')->whereIn('id', $ids)->orderBy('id')->get();
        $survivor = $merger->merge($cluster, $cluster->firstWhere('id', (int) $data['survivor_id']), 'data-health.representatives', $request->user()->id);

        return redirect()->route('data-health.representatives')
            ->with('success', 'Se unieron '.$ids->count().' fichas en la de '.$survivor->full_name.'.');
    }

    public function dismiss(Request $request, RepresentativeMerger $merger): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string']]);
        $group = $this->groupFor($merger, $data['key']);
        RepresentativeMerger::dismiss($data['key']);
        AuditTrail::log($request, 'representatives.not_duplicate', null, ['ids' => $group->all()]);

        return redirect()->route('data-health.representatives')->with('success', 'Grupo marcado como personas distintas.');
    }

    /** @return \Illuminate\Support\Collection<int, int> */
    private function groupFor(RepresentativeMerger $merger, string $key)
    {
        $item = collect($merger->plan()['review'])->firstWhere('key', $key);
        if (! $item) {
            throw ValidationException::withMessages(['key' => 'Este grupo ya no está pendiente. Recarga la página.']);
        }

        return collect($item['ids']);
    }
}
