<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:80',
            'last_name'   => 'nullable|string|max:80',
            'document_id' => 'nullable|string|max:30',
            'phone'       => 'nullable|string|max:30',
            'address'     => 'nullable|string|max:255',
            'avatar'      => 'nullable|string|max:50',
        ]);

        $user = $request->user();
        $user->update($validated);

        return response()->json([
            'message' => 'Perfil actualizado correctamente.',
            'user'    => $user->fresh(),
        ]);
    }
}