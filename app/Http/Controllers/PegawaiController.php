<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreatePegawaiUserRequest;
use App\Http\Requests\PegawaiRequest;
use App\Models\Pegawai;
use App\Models\Role;
use App\Repositories\Contracts\PegawaiRepositoryInterface;
use App\Repositories\Contracts\UnitRepositoryInterface;
use App\Services\PegawaiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PegawaiController extends Controller
{
    public function __construct(
        private readonly PegawaiService $service,
        private readonly PegawaiRepositoryInterface $pegawais,
        private readonly UnitRepositoryInterface $units,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Pegawai::class);

        return Inertia::render('Pegawai/Index', [
            'pegawais' => $this->pegawais->listVisibleTo($request->user()),
            'units' => $this->units->accessibleBy($request->user()),
            'can' => [
                'create' => $request->user()->can('create', Pegawai::class),
                'update' => $request->user()->can('pegawai.update'),
                'createUser' => $request->user()->can('pegawai.create-user'),
                'manageAccess' => $request->user()->can('user.manage-access'),
                'delete' => $request->user()->can('pegawai.delete'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Pegawai::class);

        return Inertia::render('Pegawai/Create', [
            'units' => $this->units->accessibleBy($request->user()),
            'defaultUnitId' => $request->user()->unit_id,
        ]);
    }

    public function store(PegawaiRequest $request): RedirectResponse
    {
        $this->service->create($request->validated(), $request->file('foto_profile'), $request->user());

        return redirect()->route('pegawais.index')->with('success', 'Pegawai berhasil ditambahkan.');
    }

    public function show(Pegawai $pegawai, Request $request): Response
    {
        Gate::authorize('view', $pegawai);

        $pegawai->load([
            'unit',
            'user.roles',
            'assets' => fn ($query) => $query->with('category')->latest(),
        ]);

        $canCreateUser = $request->user()->can('createUser', $pegawai);

        $assignableRoles = $canCreateUser
            ? Role::with('permissions')
                ->orderBy('name')
                ->get()
                ->filter(fn (Role $r) => $request->user()->covers($r->permissions->pluck('name')->all(), $r->unit_scope))
                ->map(fn (Role $r) => ['value' => $r->name, 'label' => $r->display_name ?? $r->name])
                ->values()
            : [];

        return Inertia::render('Pegawai/Show', [
            'pegawai' => $pegawai,
            'roles' => $assignableRoles,
            'can' => [
                'update' => $request->user()->can('update', $pegawai),
                'delete' => $request->user()->can('delete', $pegawai),
                'createUser' => $canCreateUser,
                'manageAccess' => $pegawai->user !== null
                    && $request->user()->can('user.manage-access')
                    && $request->user()->canManage($pegawai->user),
            ],
        ]);
    }

    public function edit(Pegawai $pegawai, Request $request): Response
    {
        Gate::authorize('update', $pegawai);

        $pegawai->load(['unit']);

        return Inertia::render('Pegawai/Edit', [
            'pegawai' => $pegawai,
            'units' => $this->units->accessibleBy($request->user()),
        ]);
    }

    public function update(PegawaiRequest $request, Pegawai $pegawai): RedirectResponse
    {
        $this->service->update($pegawai, $request->validated(), $request->file('foto_profile'));

        return redirect()->route('pegawais.show', $pegawai->id)->with('success', 'Data pegawai berhasil diperbarui.');
    }

    public function destroy(Pegawai $pegawai): RedirectResponse
    {
        Gate::authorize('delete', $pegawai);

        $this->service->delete($pegawai);

        return redirect()->route('pegawais.index')->with('success', 'Pegawai berhasil dihapus.');
    }

    public function createUser(CreatePegawaiUserRequest $request, Pegawai $pegawai): RedirectResponse
    {
        $this->service->createLoginForPegawai(
            $pegawai,
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('role'),
        );

        return back()->with('success', 'Akun login berhasil dibuat untuk pegawai ini.');
    }
}
