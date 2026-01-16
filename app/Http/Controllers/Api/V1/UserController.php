<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\concerns\authApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\loginRequest;
use App\Http\Requests\registerRequest;
use App\Http\Resources\userResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Exceptions\ThrottleRequestsException;

class UserController extends Controller
{
    use authApiResponse;

    public function register(registerRequest $request)
    {
        $user = DB::transaction(function () use ($request) {
            $data = $request->validated();

            return User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => 'user',
                'is_active' => true,
                'last_login_at' => null,
            ]);
        });

        if ($user instanceof \Illuminate\Http\JsonResponse) {
            return $user;
        }

        $token = $user->createToken('rag-token')->plainTextToken;
        $user->update([
            'last_login_at' => now(),
        ]);

        return $this->success([
            'token' => $token,
            'user' => new UserResource($user)
        ], 'Registered successfully.');
    }
    public function login(loginRequest $request)
    {
        $request->validated();

        if (!Auth::attempt($request->only('email', 'password'))) {
            $this->unauthorized('Invalid credentials.');
        }

        $user = Auth::user();
        if (!$user->is_active) {
            return $this->forbidden('Account is disabled.');
        }
        $user->update([
            'last_login_at' => now(),
        ]);

        $token = $user->createToken('rag-token')->plainTextToken;

        return $this->success(['user' => new userResource($user), 'token' => $token], 'Logged in successfully.');
    }

    public function testUser()
    {
        $user = auth()->user();
        return $this->success(['user' => $user], 'Logged in successfully.');
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        return $this->success(new userResource($user), 'Profile fetched successfully.');
    }

    public function updateProfile(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'memory_enabled' => 'required|boolean',
        ], [
            'memory_enabled.required' => 'حقل الذاكرة المؤقتة مطلوب.',
            'memory_enabled.boolean' => 'يجب أن يكون حقل الذاكرة المؤقتة نعم/لا.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $user->update([
            'memory_enabled' => (bool) $request->input('memory_enabled'),
        ]);

        return $this->success(['user' => $user], 'Profile updated successfully.');
    }
}