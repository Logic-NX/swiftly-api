<?php

namespace App\Console\Commands;

use App\Models\CashRegister;
use App\Models\CreditPayment;
use App\Models\Sale;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AutoCloseCashRegisters extends Command
{
    protected $signature = 'cash-registers:auto-close';
    protected $description = 'Cierra automáticamente como Cierre Z todas las cajas abiertas a las 11:59 PM';

    public function handle(): int
    {
        $openRegisters = CashRegister::where('status', 'open')->get();

        if ($openRegisters->isEmpty()) {
            $this->info('No hay cajas abiertas para cerrar.');
            return self::SUCCESS;
        }

        foreach ($openRegisters as $register) {
            $companyId = $register->company_id;
            $since = $register->opened_at;

            $salePayments = DB::table('sale_payments')
                ->join('sales', 'sale_payments.sale_id', '=', 'sales.id')
                ->where('sales.company_id', $companyId)
                ->where('sales.created_at', '>=', $since)
                ->select('sale_payments.method', 'sale_payments.currency', 'sale_payments.amount', 'sale_payments.amount_usd')
                ->get();

            $creditPayments = CreditPayment::where('company_id', $companyId)
                ->where('created_at', '>=', $since)
                ->select('method', 'currency', 'amount', 'amount_usd')
                ->get();

            $totalsByMethod = [];
            $cashInUsd = 0;
            $cashInBs = 0;

            foreach ($salePayments->concat($creditPayments) as $p) {
                $m = $p->method;
                if (!isset($totalsByMethod[$m])) {
                    $totalsByMethod[$m] = ['amount' => 0, 'amount_usd' => 0, 'currency' => $p->currency, 'count' => 0];
                }
                $totalsByMethod[$m]['amount'] = round($totalsByMethod[$m]['amount'] + (float) $p->amount, 2);
                $totalsByMethod[$m]['amount_usd'] = round($totalsByMethod[$m]['amount_usd'] + (float) $p->amount_usd, 2);
                $totalsByMethod[$m]['count']++;

                if (in_array($m, ['usd', 'efectivo_usd'])) $cashInUsd += (float) $p->amount;
                elseif (in_array($m, ['bs', 'efectivo_bs'])) $cashInBs += (float) $p->amount;
            }

            $expectedUsd = round($register->opening_usd + $cashInUsd, 2);
            $expectedBs  = round($register->opening_bs + $cashInBs, 2);
            $salesCount  = Sale::where('company_id', $companyId)->where('created_at', '>=', $since)->count();

            $register->update([
                'closed_by'        => $register->user_id,
                'status'           => 'closed',
                'closed_at'        => now(),
                'expected_usd'     => $expectedUsd,
                'expected_bs'      => $expectedBs,
                'counted_usd'      => $expectedUsd,
                'counted_bs'       => $expectedBs,
                'difference_usd'   => 0,
                'difference_bs'    => 0,
                'totals_by_method' => [
                    'closing_type'          => 'Z',
                    'auto_closed'           => true,
                    'by_method'             => $totalsByMethod,
                    'declared'              => [],
                    'pos_terminals'         => [],
                    'sales_count'           => $salesCount,
                    'credit_payments_count' => $creditPayments->count(),
                ],
                'notes' => trim(($register->notes ? $register->notes . ' | ' : '') . 'Cierre Z automático del sistema (11:59 PM).'),
            ]);
        }

        $this->info("Se cerraron automáticamente {$openRegisters->count()} caja(s).");
        return self::SUCCESS;
    }
}