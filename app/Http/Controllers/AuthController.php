<?php

namespace App\Http\Controllers;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use App\Shared\Support\MaintenanceAccessGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request, MaintenanceAccessGate $maintenanceGate): RedirectResponse|Response
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $credentials['email'] = strtolower(trim($credentials['email']));

        if (! $maintenanceGate->isAllowedEmail($credentials['email'])) {
            return $maintenanceGate->blockedResponse($request, $credentials['email'], 'login');
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            Log::info('Failed login attempt.', ['email' => $credentials['email']]);

            return back()
                ->withErrors(['email' => 'Invalid email or password.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->forget('current_workspace_id');

        Log::info('User logged in.', ['user_id' => $request->user()->id]);

        return redirect()->intended(route('app.index'));
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function register(
        Request $request,
        CreateTaskListAction $createTaskList,
        MaintenanceAccessGate $maintenanceGate,
    ): RedirectResponse|Response {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'workspace_name' => ['nullable', 'string', 'max:120'],
        ]);

        $data['email'] = strtolower(trim($data['email']));

        if (! $maintenanceGate->isAllowedEmail($data['email'])) {
            return $maintenanceGate->blockedResponse($request, $data['email'], 'register');
        }

        [$user, $workspace] = DB::transaction(function () use ($data, $createTaskList): array {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $wsName = $data['workspace_name'] ?: "{$data['name']}'s Workspace";
            $workspace = Workspace::create([
                'name' => $wsName,
                'slug' => Str::slug($wsName).'-'.Str::lower(Str::random(5)),
                'owner_id' => $user->id,
            ]);
            $workspace->users()->attach($user->id, ['role' => 'admin']);

            session(['current_workspace_id' => $workspace->id]);
            $space = Space::create([
                'workspace_id' => $workspace->id,
                'name' => 'General',
                'color' => '#7B68EE',
                'icon' => 'layers',
                'order' => 0,
            ]);
            $createTaskList->execute($space, 'Getting Started');

            return [$user, $workspace];
        });

        Auth::login($user);
        $request->session()->regenerate();
        session(['current_workspace_id' => $workspace->id]);

        Log::info('New user registered with default workspace.', [
            'user_id' => $user->id,
            'workspace_id' => $workspace->id,
        ]);

        return redirect()->route('app.index');
    }

    public function logout(Request $request): RedirectResponse
    {
        $userId = $request->user()?->id;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Log::info('User logged out.', ['user_id' => $userId]);

        return redirect()->route('login');
    }
}
