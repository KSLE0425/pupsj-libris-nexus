<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Library rule: books are borrowed and returned only at the kiosk.
 *
 * The student/faculty portal routes for borrowing and returning still exist,
 * because views build links from their route names. They now point here and
 * refuse the request, so nobody can borrow or "return" a book from a phone
 * by posting to the old endpoints. The real flow is in KioskController.
 */
class KioskOnlyController extends Controller
{
    public const MESSAGE = 'Borrowing and returning are only available at the library kiosk. Please scan the book at the kiosk terminal.';

    public function __invoke(Request $request)
    {
        if ($request->expectsJson() || $request->isJson() || $request->ajax()) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        return back()->with('error', self::MESSAGE);
    }
}
