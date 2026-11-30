<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Credit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaleController extends Controller
{
    public function store(Request $request)
    {
        // 1. VALIDACIÓN: Filtro de seguridad antes de tocar la base de datos
        $validated = $request->validate([
            'method' => 'nullable|string',
            'received' => 'required|numeric|min:0',
            'change' => 'required|numeric|min:0',
            'exchange_rate' => 'nullable|numeric|gt:0',
            'reference' => 'nullable|string',
            
            'customer_type' => 'required|string|in:final,custom',
            'customer_doc' => 'required_if:customer_type,custom|nullable|string',
            'customer_name' => 'required_if:customer_type,custom|nullable|string',
            'customer_phone' => 'nullable|string',
            'customer_address' => 'nullable|string',

            // <--- NUEVO: Campos opcionales para el crédito
            'due_date' => 'nullable|date',
            'credit_notes' => 'nullable|string|max:255',
            
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable', 
            'items.*.product_name' => 'required|string',
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.price_usd' => 'required|numeric|min:0',

            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['required', 'string', 'max:30'],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01'],
            'payments.*.currency' => ['required', 'in:BS,USD'],
            'payments.*.amount_usd' => ['required', 'numeric', 'min:0.01'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'payments.*.bank' => ['nullable', 'string', 'max:80'],
            'payments.*.sender' => ['nullable', 'string', 'max:120'],
        ]);

        $hasOpenRegister = \App\Models\CashRegister::where('company_id', $request->user()->company_id)
    ->where('status', 'open')
    ->exists();

if (!$hasOpenRegister) {
    return response()->json([
        'error' => 'La caja está cerrada. Debes abrir caja antes de facturar.'
    ], 422);
}

        // Iniciamos la transacción: "o se guarda TODO bien, o no se guarda NADA"
        DB::beginTransaction();

        try {
            $customerId = null;

            // 2. GESTIÓN DE CLIENTE (Si no es Consumidor Final)
            if ($request->customer_type === 'custom') {
                $customer = Customer::updateOrCreate(
                    [
                        'company_id' => $request->user()->company_id,
                        'document_id' => $request->customer_doc,
                    ],
                    [
                        'name' => $request->customer_name,
                        'phone' => $request->customer_phone,
                        'address' => $request->customer_address,
                    ]
                );
                $customerId = $customer->id;
            }

            $totalUsd = 0;
            $exchangeRate = $request->exchange_rate ?? 36.42;

            // Calculamos si fue pago único o mixto
            $summaryMethod = count($validated['payments']) > 1
                ? 'mixto'
                : $validated['payments'][0]['method'];

            $mainReference = $request->reference ?? ($validated['payments'][0]['reference'] ?? null);

            // 3. CREAR LA VENTA (Cabecera)
            $sale = Sale::create([
                'company_id' => $request->user()->company_id,
                'user_id' => $request->user()->id,
                'customer_id' => $customerId,
                'total_usd' => 0, 
                'total_bs' => 0,
                'exchange_rate' => $exchangeRate,
                'payment_method' => $summaryMethod,
                'reference' => $mainReference,
                'amount_received' => $request->received,
                'change_amount' => $request->change,
                'status' => 'completed'
            ]);

            // 4. GUARDAR LOS PAGOS (Tabla hija sale_payments)
            foreach ($validated['payments'] as $payment) {
                $sale->payments()->create([
                    'method'     => $payment['method'],
                    'amount'     => $payment['amount'],
                    'currency'   => $payment['currency'],
                    'amount_usd' => $payment['amount_usd'],
                    'reference'  => $payment['reference'] ?? null,
                    'bank'       => $payment['bank'] ?? null,
                    'sender'     => $payment['sender'] ?? null,
                ]);
            }

            // <--- NUEVO (PASO 4.5): CREAR CUENTA POR COBRAR SI HAY CRÉDITO/FIADO
            $creditAmountUsd = collect($validated['payments'])
                ->where('method', 'credito')
                ->sum('amount_usd');

            if ($creditAmountUsd > 0) {
                if (!$customerId || $request->customer_type === 'final') {
                    throw new \Exception('Para registrar un crédito/fiado debes seleccionar un cliente con Cédula y Nombre.');
                }

                Credit::create([
                    'company_id'  => $request->user()->company_id,
                    'customer_id' => $customerId,
                    'sale_id'     => $sale->id,
                    'total_usd'   => round($creditAmountUsd, 2),
                    'paid_usd'    => 0,
                    'balance_usd' => round($creditAmountUsd, 2),
                    'status'      => 'pending',
                    'due_date'    => $request->due_date ?? null,
                    'notes'       => $request->credit_notes ?? null,
                ]);
            }

            // 5. PROCESAR PRODUCTOS Y DESCONTAR INVENTARIO (FIFO)
            foreach ($request->items as $item) {
                $product = null;
                $productId = $item['id'] ?? null;
                $priceUsd = $item['price_usd']; 

                if ($productId) {
                    $product = Product::findOrFail($productId);
                    $priceUsd = $product->price; 
                    
                    if (!$product->is_manual) {
                        $qtyToDeduct = $item['quantity'];
                        
                        $batches = $product->batches()
                            ->where('stock', '>', 0)
                            ->orderBy('created_at', 'asc')
                            ->lockForUpdate()
                            ->get();

                        foreach ($batches as $batch) {
                            if ($qtyToDeduct <= 0) break; 

                            if ($batch->stock >= $qtyToDeduct) {
                                $batch->stock -= $qtyToDeduct;
                                $batch->save();
                                $qtyToDeduct = 0;
                            } else {
                                $qtyToDeduct -= $batch->stock;
                                $batch->stock = 0;
                                $batch->save();
                            }
                        }
                    }
                }

                $subtotalUsd = $priceUsd * $item['quantity'];
                $totalUsd += $subtotalUsd;
                
                // Guardar cada línea del ticket en sale_items
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product?->id,
                    'product_name' => $product?->name ?? $item['product_name'],
                    'quantity' => $item['quantity'],
                    'price_usd' => $priceUsd,
                ]);
            }

            // 6. ACTUALIZAR TOTALES FINALES DE LA VENTA
            $sale->update([
                'total_usd' => $totalUsd,
                'total_bs' => $totalUsd * $exchangeRate
            ]);

            // Confirmamos todos los cambios en la base de datos
            DB::commit();

            return response()->json([
                'message' => 'Venta registrada con éxito',
                'sale_id' => $sale->id,
                'payments' => $sale->load('payments')->payments,
            ], 201);

        } catch (\Exception $e) {
            // Si algo falló en el camino, deshacemos TODO para no dejar datos rotos
            DB::rollBack();
            return response()->json([
                'error' => 'Error procesando la venta',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}