<?php

namespace App\Domains\Tools\Actions;

use App\Domains\Tools\Services\SpreadsheetService;
use App\Shared\Support\ActivityRecorder;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportBankCommissionAction
{
    public function __construct(
        private readonly SpreadsheetService $spreadsheets,
    ) {}

    /**
     * Build balanced 22-column Onyx ERP Journal rows grouped by date.
     * Guarantees SUM(debit_local) === SUM(credit_local) for every date group.
     *
     * @param  array<int, array<string, mixed>>  $commissions
     * @return array<int, array<int, mixed>>
     */
    public function buildJournalRows(array $commissions): array
    {
        $debitAccount = (string) config('tools.bank_commission.debit_account', '3219010001');
        $debitCostCenter = (string) config('tools.bank_commission.debit_cost_center', '106');
        $creditAccount = (string) config('tools.bank_commission.credit_account', '1112010002');
        $creditAnalytical = (string) config('tools.bank_commission.credit_analytical_account', '2');
        $currency = (string) config('tools.bank_commission.currency', 'SAR');

        $grouped = [];
        foreach ($commissions as $item) {
            $date = (string) ($item['date'] ?? '');
            $amount = round(abs((float) ($item['amount'] ?? 0)), 2);
            if ($date === '' || $amount <= 0) {
                continue;
            }
            $grouped[$date][] = [
                'amount' => $amount,
                'cost_center' => ! empty($item['cost_center']) ? (string) $item['cost_center'] : null,
            ];
        }

        ksort($grouped);

        $rows = [];

        foreach ($grouped as $date => $items) {
            $formattedDate = Carbon::parse($date)->format('Y/m/d');
            $description = "اثبات عموله بنك الراجحي بتاريخ {$formattedDate}م";

            $dateTotalDebit = round(array_sum(array_column($items, 'amount')), 2);
            $dateTotalCredit = 0.0;

            // Row 1: Total Debit Line for this date
            $rows[] = [
                $debitAccount,          // 0: رقم الحساب
                null,                   // 1: الحساب التحليلي
                $description,           // 2: البيان
                $dateTotalDebit,        // 3: مدين محلي
                null,                   // 4: مدين أجنبي
                null,                   // 5: دائن محلي
                null,                   // 6: دائن أجنبي
                $currency,              // 7: العملة
                $debitCostCenter,       // 8: مركز التكلفة
                null,                   // 9: رقم المشروع
                null,                   // 10: رقم النشاط
                null,                   // 11: رقم المرجع
                null,                   // 12: الفرع المستفيد
                null,                   // 13: رقم المستفيد
                null,                   // 14: رقم المديونية
                null,                   // 15: طريقة احتساب الضريبة
                null,                   // 16: رقم العقد
                null,                   // 17: رقم الدفعة
                null,                   // 18: المندوب
                null,                   // 19: رقم المحصل
                null,                   // 20: رقم المسوق
                $date,                  // 21: تاريخ الإستحقاق
            ];

            // Subsequent Rows: Individual Credit Lines per Commission Transaction
            foreach ($items as $line) {
                $dateTotalCredit = round($dateTotalCredit + $line['amount'], 2);
                $rows[] = [
                    $creditAccount,         // 0: رقم الحساب
                    $creditAnalytical,      // 1: الحساب التحليلي
                    $description,           // 2: البيان
                    null,                   // 3: مدين محلي
                    null,                   // 4: مدين أجنبي
                    $line['amount'],        // 5: دائن محلي
                    null,                   // 6: دائن أجنبي
                    $currency,              // 7: العملة
                    $line['cost_center'],   // 8: مركز التكلفة (mapped by 8-digit device_number)
                    null,                   // 9: رقم المشروع
                    null,                   // 10: رقم النشاط
                    null,                   // 11: رقم المرجع
                    null,                   // 12: الفرع المستفيد
                    null,                   // 13: رقم المستفيد
                    null,                   // 14: رقم المديونية
                    null,                   // 15: طريقة احتساب الضريبة
                    null,                   // 16: رقم العقد
                    null,                   // 17: رقم الدفعة
                    null,                   // 18: المندوب
                    null,                   // 19: رقم المحصل
                    null,                   // 20: رقم المسوق
                    $date,                  // 21: تاريخ الإستحقاق
                ];
            }

            if ($dateTotalDebit !== $dateTotalCredit) {
                Log::error('Onyx bank commission journal date group imbalance detected.', [
                    'date' => $date,
                    'total_debit' => $dateTotalDebit,
                    'total_credit' => $dateTotalCredit,
                ]);
                throw new \RuntimeException("Unbalanced commission journal for {$date}: debit {$dateTotalDebit} !== credit {$dateTotalCredit}.");
            }
        }

        return $rows;
    }

    /**
     * Generate and stream the balanced 22-column Onyx ERP Bank Commission Journal `.xlsx` file.
     *
     * @param  array<int, array<string, mixed>>  $commissions
     */
    public function download(array $commissions, ?string $filename = null): StreamedResponse
    {
        $journalRows = $this->buildJournalRows($commissions);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft(true);
        $sheet->setTitle('عمولات بنك الراجحي');

        $sheet->fromArray(SpreadsheetService::ONYX_JOURNAL_HEADERS, null, 'A1');
        $sheet->getStyle('A1:V1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
        ]);

        $rowNum = 2;
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($journalRows as $line) {
            $sheet->setCellValueExplicit("A{$rowNum}", (string) $line[0], DataType::TYPE_STRING);

            if ($line[1] !== null && $line[1] !== '') {
                $sheet->setCellValueExplicit("B{$rowNum}", (string) $line[1], DataType::TYPE_STRING);
            }

            $sheet->setCellValue("C{$rowNum}", (string) $line[2]);

            if ($line[3] !== null) {
                $sheet->setCellValue("D{$rowNum}", (float) $line[3]);
                $totalDebit += (float) $line[3];
            }

            if ($line[5] !== null) {
                $sheet->setCellValue("F{$rowNum}", (float) $line[5]);
                $totalCredit += (float) $line[5];
            }

            $sheet->setCellValue("H{$rowNum}", (string) $line[7]);

            if ($line[8] !== null && $line[8] !== '') {
                $sheet->setCellValueExplicit("I{$rowNum}", (string) $line[8], DataType::TYPE_STRING);
            }

            $sheet->setCellValueExplicit("V{$rowNum}", (string) $line[21], DataType::TYPE_STRING);
            $rowNum++;
        }

        if ($rowNum > 2) {
            $lastRow = $rowNum - 1;
            $sheet->getStyle("D2:D{$lastRow}")->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle("F2:F{$lastRow}")->getNumberFormat()->setFormatCode('0.00');
        }

        foreach (['A' => 16, 'B' => 15, 'C' => 44, 'D' => 14, 'F' => 14, 'H' => 10, 'I' => 14, 'V' => 16] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $safeFilename = $filename ?: 'onyx-alrajhi-commissions-'.now()->format('Y-m-d').'.xlsx';

        Log::info('Exported Onyx ERP bank commission journal.', [
            'rows_count' => count($journalRows),
            'commissions_count' => count($commissions),
            'total_debit' => round($totalDebit, 2),
            'total_credit' => round($totalCredit, 2),
            'filename' => $safeFilename,
        ]);

        ActivityRecorder::record(
            workspaceId: null,
            subjectType: 'ToolAccountingEntry',
            subjectId: 0,
            subjectTitle: "قيد عمولة بنك الراجحي ({$safeFilename})",
            event: 'tool_exported',
            properties: [
                'entry_type' => 'bank_commission',
                'rows_count' => count($journalRows),
                'total_debit' => round($totalDebit, 2),
                'total_credit' => round($totalCredit, 2),
            ],
        );

        return $this->spreadsheets->streamXlsx($spreadsheet, $safeFilename);
    }
}
