<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    // 1. Listar todos los clientes de la empresa (para el modal Directorio)
    public function index(Request $request)
    {
        $customers = Customer::where('company_id', $request->user()->company_id)
            ->orderBy('name', 'asc')
            ->get();

        return response()->json($customers);
    }

    // 2. Buscar un cliente específico por Cédula/RIF
    public function search($document_id)
    {
        $customer = Customer::where('document_id', $document_id)
            ->where('company_id', request()->user()->company_id)
            ->first();

        if ($customer) {
            return response()->json($customer);
        }

        return response()->json(['message' => 'Cliente no encontrado'], 404);
    }
}