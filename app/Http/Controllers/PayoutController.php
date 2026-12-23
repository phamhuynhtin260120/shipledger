<?php

namespace App\Http\Controllers;

use App\Models\Payout;
use App\Models\PayoutLine;
use App\Models\Shop;
use App\Reconciliation\PayoutFileException;
use App\Reconciliation\PayoutFileReader;
use App\Reconciliation\PayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayoutController extends Controller
{
    /** File mẫu của ShipLedger. Chưa biết file thật của GHN có cột gì, nên dùng mẫu riêng. */
    public function template(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'payout');

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(array_values(PayoutFileReader::COLUMNS)));
        $writer->close();

        return response()->download($path, 'mau-doi-soat.xlsx')->deleteFileAfterSend();
    }

    public function index(Shop $shop): JsonResponse
    {
        $page = $shop->payouts()->latest('id')->paginate(20)->through(fn (Payout $payout) => $this->present($payout));

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Shop $shop, Payout $payout): JsonResponse
    {
        $lines = $payout->lines()->with('shipment.order')->orderBy('id')->get();

        return response()->json(['data' => [
            ...$this->present($payout),
            'case_id' => $payout->cases()->latest('id')->value('id'),
            'lines' => $lines->map(fn (PayoutLine $line) => [
                'id' => $line->id,
                'carrier_order_code' => $line->carrier_order_code,
                'shipment_id' => $line->shipment_id,
                'order_code' => $line->shipment?->order->code,
                'cod_amount' => $line->cod_amount,
                'cod_owed' => $line->shipment?->codOwed(),
                'fee_amount' => $line->fee_amount,
            ]),
        ]]);
    }

    public function store(Request $request, Shop $shop, PayoutFileReader $reader, PayoutService $service): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:1024', 'extensions:csv,xlsx'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'transfer_fee' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ], ['file.max' => 'File không được quá 1 MB.', 'file.extensions' => 'Chỉ nhận file CSV hoặc XLSX.']);

        /** @var UploadedFile $file */
        $file = $data['file'];

        try {
            $payout = $service->import(
                $shop,
                $reader->read($file->getRealPath(), strtolower($file->getClientOriginalExtension())),
                [
                    'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'file_hash' => hash_file('sha256', $file->getRealPath()),
                    'paid_on' => $data['paid_on'],
                    'transfer_fee' => (int) ($data['transfer_fee'] ?? 0),
                ],
                $request->user(),
            );
        } catch (PayoutFileException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return $this->show($shop, $payout)->setStatusCode(201);
    }

    public function update(Request $request, Shop $shop, Payout $payout, PayoutService $service): JsonResponse
    {
        $data = $request->validate([
            'bank_received_amount' => ['present', 'nullable', 'integer', 'min:0', 'max:1000000000000'],
        ]);

        try {
            $payout = $service->recordBankAmount($payout, $data['bank_received_amount'], $request->user());
        } catch (PayoutFileException $e) {
            throw ValidationException::withMessages(['bank_received_amount' => $e->getMessage()]);
        }

        return $this->show($shop, $payout);
    }

    /** @return array<string, mixed> */
    private function present(Payout $payout): array
    {
        return [
            'id' => $payout->id,
            'file_name' => $payout->file_name,
            'paid_on' => $payout->paid_on->toDateString(),
            'total_cod' => $payout->total_cod,
            'total_fee' => $payout->total_fee,
            'transfer_fee' => $payout->transfer_fee,
            'expected_bank_amount' => $payout->expectedBankAmount(),
            'bank_received_amount' => $payout->bank_received_amount,
            'status' => $payout->status,
        ];
    }
}
