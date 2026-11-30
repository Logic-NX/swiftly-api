<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\CreditPayment;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashRegisterController extends Controller
{
    // 1. Consultar estado actual de la caja + totales en vivo del turno
    public function current(Request $request)
    {
        $companyId = $request->user()->company_id;

        $register = CashRegister::with(['opener:id,name'])
            ->where('company_id', $companyId)
            ->where('status', 'open')
            ->latest('opened_at')
            ->first();

        if (!$register) {
            return response()->json([
                'is_open' => false,
                'register' => null,
                'summary' => null,
            ]);
        }

        $summary = $this->calculateShiftSummary($register);

        return response()->json([
            'is_open' => true,
            'register' => $register,
            'summary' => $summary,
        ]);
    }

    // 2. Abrir caja con fondo inicial (sencillo en $ y Bs)
    public function open(Request $request)
    {
        $validated = $request->validate([
            'opening_usd' => 'required|numeric|min:0',
            'opening_bs'  => 'required|numeric|min:0',
            'notes'       => 'nullable|string|max:500',
        ]);

        $user = $request->user();

        $alreadyOpen = CashRegister::where('company_id', $user->company_id)
            ->where('status', 'open')
            ->exists();

        if ($alreadyOpen) {
            return response()->json(['error' => 'Ya existe una caja abierta en este momento.'], 422);
        }

        $register = CashRegister::create([
            'company_id'  => $user->company_id,
            'user_id'     => $user->id,
            'status'      => 'open',
            'opened_at'   => now(),
            'opening_usd' => round($validated['opening_usd'], 2),
            'opening_bs'  => round($validated['opening_bs'], 2),
            'notes'       => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'message'  => 'Caja abierta correctamente.',
            'is_open'  => true,
            'register' => $register->load('opener:id,name'),
            'summary'  => $this->calculateShiftSummary($register),
        ], 201);
    }

  // 3. Cerrar turno (Corte X) o Cerrar el día acumulado (Cierre Z)
    public function close(Request $request)
    {
        $validated = $request->validate([
            'closing_type'     => 'required|in:X,Z',
            'counted_usd'      => 'required|numeric|min:0',
            'counted_bs'       => 'required|numeric|min:0',
            'declared_methods' => 'nullable|array',
            'pos_terminals'    => 'nullable|array',
            'notes'            => 'nullable|string|max:500',
            'exchange_rate' => 'nullable|numeric|min:0',
        ]);

        $user = $request->user();
        $closingType = $validated['closing_type'];

        $register = CashRegister::where('company_id', $user->company_id)
            ->where('status', 'open')
            ->latest('opened_at')
            ->first();

        if (!$register) {
            return response()->json(['error' => 'No hay ninguna caja abierta para cerrar.'], 422);
        }

        $summary = $this->calculateShiftSummary($register);

        $countedUsd = round($validated['counted_usd'], 2);
        $countedBs  = round($validated['counted_bs'], 2);

        // Si es Cierre Z, acumulamos todos los Cortes X previos desde el último Cierre Z
        $dailyConsolidated = null;
        if ($closingType === 'Z') {
            $recentClosed = CashRegister::where('company_id', $user->company_id)
                ->where('status', 'closed')
                ->where('id', '<', $register->id)
                ->latest('closed_at')
                ->limit(20)
                ->get();

            $previousXCuts = [];
            foreach ($recentClosed as $prev) {
                $prevType = $prev->totals_by_method['closing_type'] ?? 'Z';
                if ($prevType === 'Z') {
                    break;
                }
                $previousXCuts[] = $prev;
            }

            $daySalesCount   = $summary['sales_count'];
            $dayCreditsCount = $summary['credit_payments_count'];
            $dayExpectedUsd  = $summary['expected_usd'];
            $dayExpectedBs   = $summary['expected_bs'];
            $dayCountedUsd   = $countedUsd;
            $dayCountedBs    = $countedBs;
            $dayByMethod     = $summary['totals_by_method'];

            // Desglose exclusivo de los Cortes X anteriores (para la columna izquierda)
            $xCutsByMethod     = [];
            $xCutsSalesCount   = 0;
            $xCutsCreditsCount = 0;

            foreach ($previousXCuts as $xCut) {
                $meta = $xCut->totals_by_method ?? [];
                $xSales   = (int) ($meta['sales_count'] ?? 0);
                $xCredits = (int) ($meta['credit_payments_count'] ?? 0);

                $xCutsSalesCount   += $xSales;
                $xCutsCreditsCount += $xCredits;
                $daySalesCount     += $xSales;
                $dayCreditsCount   += $xCredits;

                $dayExpectedUsd = round($dayExpectedUsd + (float) $xCut->expected_usd, 2);
                $dayExpectedBs  = round($dayExpectedBs + (float) $xCut->expected_bs, 2);
                $dayCountedUsd  = round($dayCountedUsd + (float) $xCut->counted_usd, 2);
                $dayCountedBs   = round($dayCountedBs + (float) $xCut->counted_bs, 2);

                foreach (($meta['by_method'] ?? []) as $methodKey => $mData) {
                    $amt    = (float) ($mData['amount'] ?? 0);
                    $amtUsd = (float) ($mData['amount_usd'] ?? 0);
                    $curr   = $mData['currency'] ?? 'BS';
                    $cnt    = (int) ($mData['count'] ?? 0);

                    // Acumulado solo Cortes X
                    if (!isset($xCutsByMethod[$methodKey])) {
                        $xCutsByMethod[$methodKey] = ['amount' => 0, 'amount_usd' => 0, 'currency' => $curr, 'count' => 0];
                    }
                    $xCutsByMethod[$methodKey]['amount']     = round($xCutsByMethod[$methodKey]['amount'] + $amt, 2);
                    $xCutsByMethod[$methodKey]['amount_usd'] = round($xCutsByMethod[$methodKey]['amount_usd'] + $amtUsd, 2);
                    $xCutsByMethod[$methodKey]['count']      += $cnt;

                    // Acumulado Total del Día (X + Z)
                    if (!isset($dayByMethod[$methodKey])) {
                        $dayByMethod[$methodKey] = ['amount' => 0, 'amount_usd' => 0, 'currency' => $curr, 'count' => 0];
                    }
                    $dayByMethod[$methodKey]['amount']     = round($dayByMethod[$methodKey]['amount'] + $amt, 2);
                    $dayByMethod[$methodKey]['amount_usd'] = round($dayByMethod[$methodKey]['amount_usd'] + $amtUsd, 2);
                    $dayByMethod[$methodKey]['count']      += $cnt;
                }
            }

            $dailyConsolidated = [
                'x_cuts_count'          => count($previousXCuts),
                'x_cuts_ids'            => collect($previousXCuts)->pluck('id')->reverse()->values()->all(),
                'x_cuts_sales_count'    => $xCutsSalesCount,
                'x_cuts_credits_count'  => $xCutsCreditsCount,
                'x_cuts_by_method'      => $xCutsByMethod,
                'sales_count'           => $daySalesCount,
                'credit_payments_count' => $dayCreditsCount,
                'expected_usd'          => $dayExpectedUsd,
                'expected_bs'           => $dayExpectedBs,
                'counted_usd'           => $dayCountedUsd,
                'counted_bs'            => $dayCountedBs,
                'by_method'             => $dayByMethod,
            ];
        }
        
        $auditPayload = [
            'closing_type'          => $closingType,
            'by_method'             => $summary['totals_by_method'],
            'declared'              => $validated['declared_methods'] ?? [],
            'pos_terminals'         => $validated['pos_terminals'] ?? [],
            'sales_count'           => $summary['sales_count'],
            'credit_payments_count' => $summary['credit_payments_count'],
            'daily_consolidated'    => $dailyConsolidated,
            'exchange_rate' => round((float) ($validated['exchange_rate'] ?? 0), 2),
        ];

        $register->update([
            'closed_by'        => $user->id,
            'status'           => 'closed',
            'closed_at'        => now(),
            'expected_usd'     => $summary['expected_usd'],
            'expected_bs'      => $summary['expected_bs'],
            'counted_usd'      => $countedUsd,
            'counted_bs'       => $countedBs,
            'difference_usd'   => round($countedUsd - $summary['expected_usd'], 2),
            'difference_bs'    => round($countedBs - $summary['expected_bs'], 2),
            'totals_by_method' => $auditPayload,
            'notes'            => $validated['notes'] ?? $register->notes,
        ]);

        return response()->json([
            'message'  => $closingType === 'X' ? 'Corte X (cambio de turno) guardado.' : 'Cierre Z del día guardado.',
            'is_open'  => false,
            'register' => $register->load(['opener:id,name', 'closer:id,name']),
        ]);
    }
    

    // 4. Historial de cierres de caja (para auditoría en Admin)
    public function history(Request $request)
    {
        $registers = CashRegister::with(['opener:id,name', 'closer:id,name'])
            ->where('company_id', $request->user()->company_id)
            ->latest('opened_at')
            ->limit(30)
            ->get();

        return response()->json($registers);
    }

    // Helper interno: suma ventas + abonos de créditos desde que se abrió la caja
    private function calculateShiftSummary(CashRegister $register): array
    {
        $companyId = $register->company_id;
        $since = $register->opened_at;

        // 1. Pagos de ventas del turno
        $salePayments = DB::table('sale_payments')
            ->join('sales', 'sale_payments.sale_id', '=', 'sales.id')
            ->where('sales.company_id', $companyId)
            ->where('sales.created_at', '>=', $since)
            ->select('sale_payments.method', 'sale_payments.currency', 'sale_payments.amount', 'sale_payments.amount_usd')
            ->get();

        // 2. Abonos a créditos cobrados durante el turno
        $creditPayments = CreditPayment::where('company_id', $companyId)
            ->where('created_at', '>=', $since)
            ->select('method', 'currency', 'amount', 'amount_usd')
            ->get();

        $allPayments = $salePayments->concat($creditPayments);

        $totalsByMethod = [];
        $cashInUsd = 0;
        $cashInBs  = 0;

        foreach ($allPayments as $p) {
            $method = $p->method;
            if (!isset($totalsByMethod[$method])) {
                $totalsByMethod[$method] = [
                    'amount'     => 0,
                    'amount_usd' => 0,
                    'currency'   => $p->currency,
                    'count'      => 0,
                ];
            }

            $totalsByMethod[$method]['amount']     = round($totalsByMethod[$method]['amount'] + (float) $p->amount, 2);
            $totalsByMethod[$method]['amount_usd'] = round($totalsByMethod[$method]['amount_usd'] + (float) $p->amount_usd, 2);
            $totalsByMethod[$method]['count']++;

            // Sumar efectivo físico que entra a la gaveta
            if (in_array($method, ['usd', 'efectivo_usd'])) {
                $cashInUsd += (float) $p->amount;
            } elseif (in_array($method, ['bs', 'efectivo_bs'])) {
                $cashInBs += (float) $p->amount;
            }
        }

        // Restar vueltos entregados en efectivo durante el turno (si aplica)
        $salesCount = Sale::where('company_id', $companyId)
            ->where('created_at', '>=', $since)
            ->count();

        return [
            'sales_count'           => $salesCount,
            'credit_payments_count' => $creditPayments->count(),
            'opening_usd'           => (float) $register->opening_usd,
            'opening_bs'            => (float) $register->opening_bs,
            'expected_usd'          => round($register->opening_usd + $cashInUsd, 2),
            'expected_bs'           => round($register->opening_bs + $cashInBs, 2),
            'totals_by_method'      => $totalsByMethod,
        ];
    }
}