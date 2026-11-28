<?php

namespace App\Http\Controllers;

use App\Models\Credit;
use App\Models\CreditPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CreditController extends Controller
{
    // Listar cuentas por cobrar de la empresa
    public function index(Request $request)
    {
        $companyId = $request->user()->company_id;
        $status = $request->query('status', 'open'); // 'open' (pending+partial), 'paid', 'all'

        $query = Credit::with(['customer', 'payments.user'])
            ->where('company_id', $companyId)
            ->latest();

        if ($status === 'open') {
            $query->whereIn('status', ['pending', 'partial']);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        $credits = $query->get();

        return response()->json([
            'summary' => [
                'total_receivable_usd' => round($credits->whereIn('status', ['pending', 'partial'])->sum('balance_usd'), 2),
                'open_count' => $credits->whereIn('status', ['pending', 'partial'])->count(),
            ],
            'credits' => $credits,
        ]);
    }

    // Registrar un abono (en Bs o USD)
    public function storePayment(Request $request, $id)
    {
        $validated = $request->validate([
            'method' => 'required|string|max:30',
            'amount' => 'required|numeric|min:0.01',
            'currency' => 'required|in:USD,BS',
            'exchange_rate' => 'required|numeric|min:0.01',
            'reference' => 'nullable|string|max:100',
            'bank' => 'nullable|string|max:80',
            'sender' => 'nullable|string|max:120',
        ]);

        $user = $request->user();

        return DB::transaction(function () use ($validated, $id, $user) {
            $credit = Credit::where('company_id', $user->company_id)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($credit->status === 'paid' || $credit->balance_usd <= 0) {
                return response()->json(['error' => 'Este crédito ya está saldado.'], 422);
            }

            $amountUsd = $validated['currency'] === 'USD'
                ? round($validated['amount'], 2)
                : round($validated['amount'] / $validated['exchange_rate'], 2);

            // Evita que un redondeo de céntimos deje el saldo negativo
            $appliedUsd = min($amountUsd, $credit->balance_usd);

            $payment = CreditPayment::create([
                'credit_id' => $credit->id,
                'company_id' => $user->company_id,
                'user_id' => $user->id,
                'method' => $validated['method'],
                'amount' => round($validated['amount'], 2),
                'currency' => $validated['currency'],
                'exchange_rate' => $validated['exchange_rate'],
                'amount_usd' => $appliedUsd,
                'reference' => $validated['reference'] ?? null,
                'bank' => $validated['bank'] ?? null,
                'sender' => $validated['sender'] ?? null,
            ]);

            $credit->paid_usd = round($credit->paid_usd + $appliedUsd, 2);
            $credit->balance_usd = max(0, round($credit->total_usd - $credit->paid_usd, 2));
            $credit->status = $credit->balance_usd <= 0.01 ? 'paid' : 'partial';

            if ($credit->status === 'paid') {
                $credit->balance_usd = 0;
            }

            $credit->save();

            return response()->json([
                'message' => 'Abono registrado correctamente.',
                'credit' => $credit->load(['customer', 'payments.user']),
                'payment' => $payment,
            ]);
        });
    }
}