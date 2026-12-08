<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(Request $r)
    {
        abort_unless($r->user()->isAdmin(), 403, 'This action is unauthorized.');
        return response()->json([
            'data' => User::orderBy('id')->get(['id', 'name', 'email', 'role', 'created_at']),
        ]);
    }

    public function store(Request $r, ActivityService $a)
    {
        abort_unless($r->user()->isAdmin(), 403, 'This action is unauthorized.');
        $data = $r->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|in:admin,operator,customer',
        ]);

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
        $user->role = $data['role'];
        $user->save();

        $a->log('user.created', 'user', $user->id, "{$user->email} ({$user->role})");

        return response()->json(['data' => $user->only(['id', 'name', 'email', 'role', 'created_at'])], 201);
    }

    public function update(Request $r, User $user, ActivityService $a)
    {
        abort_unless($r->user()->isAdmin(), 403, 'This action is unauthorized.');
        $data = $r->validate([
            'name' => 'sometimes|string|max:120',
            'role' => 'sometimes|in:admin,operator,customer',
        ]);

        if (isset($data['role']) && $user->id === $r->user()->id && $data['role'] !== 'admin') {
            return response()->json([
                'message' => 'You cannot change your own admin role.',
                'errors' => ['role' => ['You cannot change your own admin role.']],
            ], 422);
        }

        if (isset($data['name'])) {
            $user->name = $data['name'];
        }
        if (isset($data['role'])) {
            $user->role = $data['role'];
        }
        $user->save();

        $a->log('user.updated', 'user', $user->id, "{$user->email} ({$user->role})");

        return response()->json(['data' => $user->only(['id', 'name', 'email', 'role', 'created_at'])]);
    }

    public function destroy(Request $r, User $user, ActivityService $a)
    {
        abort_unless($r->user()->isAdmin(), 403, 'This action is unauthorized.');

        if ($user->id === $r->user()->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }

        if ($user->shipments()->exists() || $user->trackingEvents()->exists() || $user->reportedExceptions()->exists()) {
            return response()->json([
                'message' => 'This user still has related shipments, tracking events or exceptions and cannot be deleted.',
                'errors' => ['user' => ['Reassign or delete the related records first.']],
            ], 422);
        }

        $info = "{$user->email} ({$user->role})";
        $id = $user->id;
        $user->delete();

        $a->log('user.deleted', 'user', $id, $info);

        return response()->noContent();
    }
}
