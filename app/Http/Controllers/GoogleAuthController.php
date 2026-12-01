<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class GoogleAuthController extends Controller
{
    public function redirect() {
        return Socialite::driver('google')->stateless()->redirect();
    }

    public function callback() {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
            
            // Check if user exists by email
            $user = User::where('email', $googleUser->getEmail())->first();

            if ($user) {
                // Update their Google ID if they already exist
                $user->update(['google_id' => $googleUser->getId()]);
            } else {
                // Create a new user (Default role: Teacher)
                $user = User::create([
                    'google_id' => $googleUser->getId(),
                    'full_name' => $googleUser->getName(),
                    'email' => $googleUser->getEmail(),
                    'username' => strtolower(str_replace(' ', '', $googleUser->getName())) . rand(10, 99), // Generate unique username
                    'role' => 'teacher', // Default role
                    'status' => 'active',
                ]);
            }

            Auth::login($user, true);
            audit('LOGIN_GOOGLE', 'user', $user->user_id);
            return redirect()->route('dashboard')->with('success', 'Logged in with Google!');

        } catch (\Throwable $e) {
            return redirect()->route('login')->with('error', 'Google Login failed: ' . $e->getMessage());
        }
    }
}
