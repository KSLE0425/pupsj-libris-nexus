<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    // REGISTER STUDENT
    public function register(Request $request)
    {

        $request->validate([
            'student_number' => 'required|unique:students',
            'first_name' => 'required|string',
            'last_name' => 'required|string',
            'program' => 'required|string',
            'year_level' => 'required|string',
            'email' => ['required', 'string', 'email', 'regex:/^.+@.+\..+$/', 'unique:students'],
            'password' => 'required|min:6',
        ]);

        $student = Student::create([
            'student_number' => $request->student_number,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'program' => $request->program,
            'year_level' => $request->year_level,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            // Same approval workflow as the web registration form. Without this,
            // the column default ("active") made API sign-ups usable immediately,
            // with no admin review.
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Registration received. Your account is pending admin approval.',
            'student' => $student,
        ]);

    }

    // LOGIN STUDENT
    public function login(Request $request)
    {

        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $student = Student::where('email', $request->email)->first();

        if (! $student || ! Hash::check($request->password, $student->password)) {
            return response()->json([
                'message' => 'Invalid credentials',
            ], 401);
        }

        // Same account checks as the web login.
        if (in_array($student->status, ['pending', 'rejected'], true)) {
            return response()->json([
                'message' => $student->status === 'pending'
                    ? 'Your account is still pending approval.'
                    : 'Your account has been rejected. Please contact the library.',
            ], 403);
        }

        return response()->json([
            'message' => 'Login successful',
            'student' => $student,
        ]);

    }
}
