<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CompanyController extends Controller
{
    public function index()
    {
        $companies = Company::withCount(['users', 'sales'])
            ->with(['users' => fn ($q) => $q->select('id', 'company_id', 'name', 'email', 'role')])
            ->latest()
            ->get();

        return response()->json($companies);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'                  => 'required|string|max:120',
            'document_id'           => 'required|string|max:40',
            'phone'                 => 'nullable|string|max:30',
            'address'               => 'nullable|string|max:255',
            'current_exchange_rate' => 'nullable|numeric|min:0',
            'allow_manual_prices'   => 'boolean',
            // Cuenta Admin base obligatoria
            'admin_name'            => 'required|string|max:100',
            'admin_email'           => 'required|email|unique:users,email',
            'admin_password'        => 'required|string|min:6',
            // Cuenta Cajero base opcional
            'create_cashier'        => 'boolean',
            'cashier_name'          => 'nullable|required_if:create_cashier,true|string|max:100',
            'cashier_email'         => 'nullable|required_if:create_cashier,true|email|unique:users,email',
            'cashier_password'      => 'nullable|required_if:create_cashier,true|string|min:6',
        ]);

        return DB::transaction(function () use ($data) {
            $company = Company::create([
                'name'                  => $data['name'],
                'document_id'           => $data['document_id'],
                'phone'                 => $data['phone'] ?? null,
                'address'               => $data['address'] ?? null,
                'current_exchange_rate' => $data['current_exchange_rate'] ?? 36.42,
                'allow_manual_prices'   => $data['allow_manual_prices'] ?? true,
                'is_active'             => true,
            ]);

            User::create([
                'company_id' => $company->id,
                'name'       => $data['admin_name'],
                'email'      => $data['admin_email'],
                'password'   => Hash::make($data['admin_password']),
                'role'       => 'admin',
            ]);

            if (!empty($data['create_cashier'])) {
                User::create([
                    'company_id' => $company->id,
                    'name'       => $data['cashier_name'],
                    'email'      => $data['cashier_email'],
                    'password'   => Hash::make($data['cashier_password']),
                    'role'       => 'cashier',
                ]);
            }

            return response()->json([
                'message' => 'Empresa y cuentas base creadas correctamente.',
                'company' => $company->loadCount(['users', 'sales'])->load('users:id,company_id,name,email,role'),
            ], 201);
        });
    }

    public function update(Request $request, Company $company)
    {
        $data = $request->validate([
            'name'                  => 'required|string|max:120',
            'document_id'           => 'required|string|max:40',
            'phone'                 => 'nullable|string|max:30',
            'address'               => 'nullable|string|max:255',
            'current_exchange_rate' => 'nullable|numeric|min:0',
            'allow_manual_prices'   => 'boolean',
            'is_active'             => 'boolean',
        ]);

        $company->update($data);

        return response()->json([
            'message' => 'Empresa actualizada.',
            'company' => $company->fresh()->loadCount(['users', 'sales'])->load('users:id,company_id,name,email,role'),
        ]);
    }

    public function toggleStatus(Company $company)
    {
        $company->update(['is_active' => !$company->is_active]);

        return response()->json([
            'message'   => $company->is_active ? 'Empresa activada.' : 'Empresa suspendida.',
            'is_active' => $company->is_active,
        ]);
    }

    /**
     * Modo Soporte: permite al Master entrar como Admin de la empresa seleccionada.
     */
    public function impersonate(Company $company)
    {
        $admin = $company->users()->where('role', 'admin')->first();

        if (!$admin) {
            return response()->json([
                'error' => 'Esta empresa aún no tiene una cuenta administrativa configurada.'
            ], 422);
        }

        $token = $admin->createToken('master-impersonation')->plainTextToken;

        return response()->json([
            'token'   => $token,
            'user'    => $admin->load('company'),
            'company' => $company,
        ]);
    }
}