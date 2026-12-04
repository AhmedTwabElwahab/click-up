<?php

namespace App\Domains\Tools\Services;

use App\Domains\Tools\Models\ToolBranch;
use App\Domains\Tools\Models\ToolBranchMetric;
use App\Domains\Tools\Models\ToolCashierAudit;
use App\Domains\Tools\Models\ToolCashierInput;
use App\Domains\Tools\Models\ToolMetric;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SpreadsheetService
{
    /**
     * Read heading-keyed rows from .xlsx, .xls, or .csv without any background daemon.
     *
     * @return array<int, array<string, mixed>>
     */
    public function readRows(UploadedFile $file): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $rawRows = $sheet->toArray(null, true, false, false);

        if (count($rawRows) < 2) {
            return [];
        }

        $headers = array_map(function ($header): string {
            $clean = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $header));

            return strtolower(str_replace(' ', '_', $clean));
        }, $rawRows[0]);

        $records = [];
        for ($i = 1; $i < count($rawRows); $i++) {
            $row = $rawRows[$i];
            $assoc = [];
            $hasAnyValue = false;

            foreach ($headers as $colIdx => $key) {
                if ($key === '') {
                    continue;
                }
                $val = $row[$colIdx] ?? null;
                if ($val !== null && trim((string) $val) !== '') {
                    $hasAnyValue = true;
                }
                $assoc[$key] = is_string($val) ? trim($val) : $val;
            }

            if ($hasAnyValue) {
                $records[] = $assoc;
            }
        }

        return $records;
    }

    public function parseFlexibleDate(mixed $rawDate): ?Carbon
    {
        if ($rawDate === null || $rawDate === '') {
            return null;
        }

        if (is_numeric($rawDate)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $rawDate));
            } catch (Throwable) {
                return null;
            }
        }

        $value = trim((string) $rawDate);
        foreach (['Y-m-d', 'j/m/Y', 'd/m/Y', 'n/j/Y', 'm/d/Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $value);
                if ($parsed !== false) {
                    return $parsed;
                }
            } catch (Throwable) {
                // Try next date format
            }
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * DRY 22-column RTL Accounting Entries ERP Export (used by both Network & Cash Entries).
     *
     * @param  Collection<int, \App\Domains\Tools\Models\ToolAccountingEntry>  $entries
     */
    public function downloadAccountingEntries(Collection $entries, string $filename): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft(true);
        $sheet->setTitle('Entries');

        $headings = [
            'رقم الحساب',
            'الحساب التحليلي',
            'البيان',
            'مدين محلي',
            'مدين أجنبي',
            'دائن محلي',
            'دائن أجنبي',
            'العملة',
            'مركز التكلفة',
            'رقم المشروع',
            'رقم النشاط',
            'رقم المرجع',
            'الفرع المستفيد',
            'رقم المستفيد',
            'رقم المديونية',
            'طريقة احتساب الضريبة',
            'رقم العقد',
            'رقم الدفعة',
            'المندوب',
            'رقم المحصل',
            'رقم المسوق',
            'تاريخ الإستحقاق',
        ];

        $sheet->fromArray($headings, null, 'A1');
        $sheet->getStyle('A1:V1')->getFont()->setBold(true);

        $rowNum = 2;
        foreach ($entries as $entry) {
            $sheet->fromArray([
                $entry->account_number,
                $entry->analytical_account ?? '',
                $entry->description ?? '',
                $entry->debit_local ?? 0,
                '',
                $entry->credit_local ?? 0,
                '',
                $entry->currency ?? 'SAR',
                $entry->cost_center ?? '',
                '', '', '', '', '', '', '', '', '', '', '', '',
                $entry->due_date ? Carbon::parse($entry->due_date)->format('j/m/Y') : '',
            ], null, "A{$rowNum}");
            $rowNum++;
        }

        return $this->streamXlsx($spreadsheet, $filename);
    }

    /**
     * Multi-Sheet (single/all) or Single-Sheet Styled (range) Box Audits Excel Export with live Diff formulas.
     */
    public function downloadBoxAuditReport(
        int $workspaceId,
        string $exportType,
        ?string $date,
        ?string $fromDate,
        ?string $toDate,
        string $filename,
    ): StreamedResponse {
        $spreadsheet = new Spreadsheet;

        $branchIds = ToolCashierInput::where('workspace_id', $workspaceId)
            ->select('branch_id')
            ->distinct()
            ->pluck('branch_id')
            ->merge(
                ToolCashierAudit::where('workspace_id', $workspaceId)
                    ->select('branch_id')
                    ->distinct()
                    ->pluck('branch_id')
            )
            ->unique()
            ->values();

        $branchesById = ToolBranch::where('workspace_id', $workspaceId)
            ->whereIn('id', $branchIds)
            ->get()
            ->keyBy('id');

        if ($exportType === 'range') {
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setRightToLeft(true);
            $sheet->setTitle('ALL');
            $startRow = 1;

            foreach ($branchIds as $branchId) {
                $branchLabel = $branchesById[$branchId]->name ?? "الفرع {$branchId}";
                $sheet->mergeCells("A{$startRow}:M{$startRow}");
                $sheet->setCellValue("A{$startRow}", $branchLabel);
                $sheet->getStyle("A{$startRow}")->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('FFFFFF');
                $sheet->getStyle("A{$startRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("A{$startRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('4B5563');
                $startRow++;

                $rowsWritten = $this->populateBranchAuditGrid($sheet, $workspaceId, (int) $branchId, $startRow, null, $fromDate, $toDate, true);
                $startRow += max($rowsWritten, 3) + 2;
            }

            return $this->streamXlsx($spreadsheet, $filename);
        }

        // Single date or All dates -> one sheet per branch
        if ($branchIds->isEmpty()) {
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setRightToLeft(true);
            $sheet->setTitle('جرد الصناديق');
            $sheet->setCellValue('A1', 'لا توجد بيانات جرد مطابقة للفترة المحددة');

            return $this->streamXlsx($spreadsheet, $filename);
        }

        $spreadsheet->removeSheetByIndex(0);
        foreach ($branchIds as $idx => $branchId) {
            $sheet = $spreadsheet->createSheet($idx);
            $sheet->setRightToLeft(true);
            $rawTitle = $branchesById[$branchId]->name ?? "الفرع {$branchId}";
            $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', '-', $rawTitle), 0, 31));
            $this->populateBranchAuditGrid($sheet, $workspaceId, (int) $branchId, 1, $exportType === 'single' ? $date : null, null, null, false);
        }

        return $this->streamXlsx($spreadsheet, $filename);
    }

    private function populateBranchAuditGrid(
        \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet,
        int $workspaceId,
        int $branchId,
        int $startRow,
        ?string $date,
        ?string $from,
        ?string $to,
        bool $styled,
    ): int {
        $cashiers = ToolCashierInput::where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->select('cashier_number')
            ->distinct()
            ->pluck('cashier_number')
            ->merge(
                ToolCashierAudit::where('workspace_id', $workspaceId)
                    ->where('branch_id', $branchId)
                    ->select('cashier_number')
                    ->distinct()
                    ->pluck('cashier_number')
            )
            ->unique()
            ->values();

        $allDates = ToolCashierInput::where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->when($date, fn ($q) => $q->whereDate('input_date', $date))
            ->when($from && $to, fn ($q) => $q->whereBetween('input_date', [$from, $to]))
            ->select('input_date')
            ->distinct()
            ->pluck('input_date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->merge(
                ToolCashierAudit::where('workspace_id', $workspaceId)
                    ->where('branch_id', $branchId)
                    ->when($date, fn ($q) => $q->whereDate('audit_date', $date))
                    ->when($from && $to, fn ($q) => $q->whereBetween('audit_date', [$from, $to]))
                    ->select('audit_date')
                    ->distinct()
                    ->pluck('audit_date')
                    ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            )
            ->unique()
            ->sort()
            ->values();

        $colIndex = 1;
        $headers = ['تاريخ', 'رصيد', 'كاش', 'شبكة', 'مرتجع', 'الفرق'];

        foreach ($cashiers as $cashierNumber) {
            $cStart = Coordinate::stringFromColumnIndex($colIndex);
            $cEnd = Coordinate::stringFromColumnIndex($colIndex + 5);
            $sheet->mergeCells("{$cStart}{$startRow}:{$cEnd}{$startRow}");
            $sheet->setCellValue("{$cStart}{$startRow}", "كاشير {$cashierNumber}");
            $sheet->getStyle("{$cStart}{$startRow}")->getFont()->setBold(true)->setSize(12);
            $sheet->getStyle("{$cStart}{$startRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            if ($styled) {
                $sheet->getStyle("{$cStart}{$startRow}")->getFont()->getColor()->setRGB('FFFFFF');
                $sheet->getStyle("{$cStart}{$startRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('6B7280');
            }

            $headerRow = $startRow + 1;
            foreach ($headers as $offset => $title) {
                $col = Coordinate::stringFromColumnIndex($colIndex + $offset);
                $sheet->setCellValue("{$col}{$headerRow}", $title);
                $sheet->getStyle("{$col}{$headerRow}")->getFont()->setBold(true);
                $sheet->getStyle("{$col}{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                if ($styled) {
                    $sheet->getStyle("{$col}{$headerRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D1D5DB');
                    $sheet->getStyle("{$col}{$headerRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                }
            }

            $inputs = ToolCashierInput::where('workspace_id', $workspaceId)
                ->where('branch_id', $branchId)
                ->where('cashier_number', $cashierNumber)
                ->when($date, fn ($q) => $q->whereDate('input_date', $date))
                ->when($from && $to, fn ($q) => $q->whereBetween('input_date', [$from, $to]))
                ->select(
                    'input_date',
                    DB::raw('SUM(cash_value) as total_cash'),
                    DB::raw('SUM(network_value) as total_network'),
                    DB::raw('SUM(sales_return) as total_sales_return'),
                )
                ->groupBy('input_date')
                ->get()
                ->keyBy(fn ($i) => Carbon::parse($i->input_date)->format('Y-m-d'));

            $balances = ToolCashierAudit::where('workspace_id', $workspaceId)
                ->where('branch_id', $branchId)
                ->where('cashier_number', $cashierNumber)
                ->when($date, fn ($q) => $q->whereDate('audit_date', $date))
                ->when($from && $to, fn ($q) => $q->whereBetween('audit_date', [$from, $to]))
                ->select('audit_date', DB::raw('SUM(balance) as total_balance'))
                ->groupBy('audit_date')
                ->get()
                ->keyBy(fn ($b) => Carbon::parse($b->audit_date)->format('Y-m-d'));

            $dataRow = $startRow + 2;
            $zebra = false;

            foreach ($allDates as $ymd) {
                $tx = $inputs[$ymd] ?? null;
                $bal = $balances[$ymd] ?? null;

                $cDate = Coordinate::stringFromColumnIndex($colIndex);
                $cBal = Coordinate::stringFromColumnIndex($colIndex + 1);
                $cCash = Coordinate::stringFromColumnIndex($colIndex + 2);
                $cNet = Coordinate::stringFromColumnIndex($colIndex + 3);
                $cRet = Coordinate::stringFromColumnIndex($colIndex + 4);
                $cDiff = Coordinate::stringFromColumnIndex($colIndex + 5);

                $sheet->setCellValue("{$cDate}{$dataRow}", Carbon::parse($ymd)->format('d/m/Y'));
                $sheet->setCellValue("{$cBal}{$dataRow}", $bal ? (float) $bal->total_balance : 0);
                $sheet->setCellValue("{$cCash}{$dataRow}", $tx ? (float) $tx->total_cash : 0);
                $sheet->setCellValue("{$cNet}{$dataRow}", $tx ? (float) $tx->total_network : 0);
                $sheet->setCellValue("{$cRet}{$dataRow}", $tx ? (float) $tx->total_sales_return : 0);
                $sheet->setCellValue("{$cDiff}{$dataRow}", "={$cBal}{$dataRow}-({$cCash}{$dataRow}+{$cNet}{$dataRow}+{$cRet}{$dataRow})");

                if ($styled) {
                    for ($k = 0; $k <= 5; $k++) {
                        $cell = Coordinate::stringFromColumnIndex($colIndex + $k).$dataRow;
                        $sheet->getStyle($cell)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                        $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID)
                            ->getStartColor()->setRGB($zebra ? 'F3F4F6' : 'FFFFFF');
                    }
                    $zebra = ! $zebra;
                }

                $dataRow++;
            }

            $colIndex += 7;
        }

        for ($i = 1; $i < max($colIndex, 7); $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(14);
        }

        return $allDates->count() + 2;
    }

    /**
     * Styled RTL Branch Metrics Excel Report (with optional single-date or date-range filter fixed).
     */
    public function downloadBranchMetricsReport(int $workspaceId, ?string $date, string $filename): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft(true);
        $sheet->setTitle('مؤشرات الفروع');

        $metrics = ToolMetric::where('workspace_id', $workspaceId)->orderBy('order')->orderBy('id')->get();
        $branches = ToolBranch::where('workspace_id', $workspaceId)->orderBy('id')->get();

        $totalsByBranchMetric = ToolBranchMetric::where('workspace_id', $workspaceId)
            ->when($date, fn ($q) => $q->whereDate('metric_date', $date))
            ->select('branch_id', 'metric_id', DB::raw('SUM(value) as total'))
            ->groupBy('branch_id', 'metric_id')
            ->get()
            ->keyBy(fn ($r) => "{$r->branch_id}:{$r->metric_id}");

        $headings = array_merge(['اسم الفرع'], $metrics->pluck('name')->all());
        $sheet->fromArray($headings, null, 'A1');

        $rowNum = 2;
        $columnTotals = array_fill(0, $metrics->count(), 0.0);

        foreach ($branches as $branch) {
            $line = [$branch->name];
            foreach ($metrics as $mIdx => $metric) {
                $val = (float) ($totalsByBranchMetric["{$branch->id}:{$metric->id}"]->total ?? 0);
                $line[] = $val;
                $columnTotals[$mIdx] += $val;
            }
            $sheet->fromArray($line, null, "A{$rowNum}");
            $rowNum++;
        }

        $sheet->fromArray(array_merge(['الإجمالي'], $columnTotals), null, "A{$rowNum}");

        $lastCol = Coordinate::stringFromColumnIndex(max(1, count($headings)));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $sheet->getStyle("A2:{$lastCol}{$rowNum}")->applyFromArray([
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            'numberFormat' => ['formatCode' => '#,##0.00'],
        ]);

        $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E5E7EB']],
        ]);

        for ($i = 1; $i <= count($headings); $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        return $this->streamXlsx($spreadsheet, $filename);
    }

    private function streamXlsx(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
