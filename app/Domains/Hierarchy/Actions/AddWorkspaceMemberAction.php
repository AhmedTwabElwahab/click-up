<?php

namespace App\Domains\Hierarchy\Actions;

use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use App\Shared\Support\ActivityRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AddWorkspaceMemberAction
{
    /**
     * @return array{user: User, role: string, was_created: bool}
     */
    public function execute(Workspace $workspace, User $actor, string $name, string $email, string $role): array
    {
        $normalizedEmail = Str::lower(trim($email));
        $wasCreated = false;

        $targetUser = DB::transaction(function () use ($workspace, $name, $normalizedEmail, $role, &$wasCreated): User {
            $existing = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

            if ($existing) {
                $alreadyMember = $workspace->users()->where('users.id', $existing->id)->exists();
                if ($alreadyMember) {
                    throw ValidationException::withMessages([
                        'email' => ['This user is already a member of this workspace.'],
                    ]);
                }

                $workspace->users()->attach($existing->id, ['role' => $role]);

                return $existing;
            }

            $wasCreated = true;
            $newUser = User::create([
                'name' => trim($name),
                'email' => $normalizedEmail,
                'password' => Str::password(24),
            ]);

            $workspace->users()->attach($newUser->id, ['role' => $role]);

            return $newUser;
        });

        if ($wasCreated) {
            try {
                $token = Password::broker()->createToken($targetUser);
                $targetUser->sendPasswordResetNotification($token);
            } catch (Throwable $exception) {
                Log::warning('Invite password reset notification could not be dispatched.', [
                    'workspace_id' => $workspace->id,
                    'user_id' => $targetUser->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        Log::info('Workspace member added.', [
            'workspace_id' => $workspace->id,
            'actor_id' => $actor->id,
            'member_id' => $targetUser->id,
            'role' => $role,
            'was_created' => $wasCreated,
        ]);

        ActivityRecorder::record(
            workspaceId: $workspace->id,
            subjectType: 'WorkspaceMember',
            subjectId: $targetUser->id,
            subjectTitle: $targetUser->name,
            event: 'member_added',
            properties: ['email' => $targetUser->email, 'new' => $role, 'was_created' => $wasCreated],
            userId: $actor->id,
        );

        return [
            'user' => $targetUser,
            'role' => $role,
            'was_created' => $wasCreated,
        ];
    }
}
