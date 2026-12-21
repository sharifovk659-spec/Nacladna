<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use App\Core\Database;
use App\Core\Logger;

class PdfService
{
    private const FOOTER = 'Создано в SAVFIN · nakladna.inovaauto.com';

    public function generate(array $invoice, array $items, array $company, ?string $qrImageDataUri = null, ?string $qrPublicUrl = null, ?string $orderNumber = null, ?string $agentName = null): void
    {
        $bytes = $this->renderInvoiceBytes($invoice, $items, $company, $qrImageDataUri, $qrPublicUrl, $orderNumber, $agentName);
        $this->stream($bytes, 'invoice-' . $invoice['invoice_number'] . '.pdf', false);
    }

    public function download(array $invoice, array $items, array $company, ?string $qrImageDataUri = null, ?string $qrPublicUrl = null, ?string $orderNumber = null, ?string $agentName = null): void
    {
        $bytes = $this->renderInvoiceBytes($invoice, $items, $company, $qrImageDataUri, $qrPublicUrl, $orderNumber, $agentName);
        $this->stream($bytes, 'invoice-' . $invoice['invoice_number'] . '.pdf', true);
    }

    public function renderInvoiceBytes(array $invoice, array $items, array $company, ?string $qrImageDataUri = null, ?string $qrPublicUrl = null, ?string $orderNumber = null, ?string $agentName = null): string
    {
        $html  = $this->buildHtml($invoice, $items, $company, $orderNumber, $agentName);
        $bytes = $this->render($html);

        $path = $this->savePdf($bytes, 'invoice-' . $invoice['invoice_number'], (int)$invoice['company_id']);
        if ($path) {
            Database::getInstance()->prepare("UPDATE invoices SET pdf_path=? WHERE id=?")->execute([$path, $invoice['id']]);
        }
        return $bytes;
    }

    /** Return document (Возврат товара). */
    public function generateReturn(array $return, array $items, array $company): void
    {
        $this->stream($this->renderReturnBytes($return, $items, $company), 'return-' . $return['return_number'] . '.pdf', false);
    }

    public function renderReturnBytes(array $return, array $items, array $company): string
    {
        return $this->render($this->buildReturnHtml($return, $items, $company));
    }

    /** Purchase / goods-receipt document. */
    public function generatePurchase(array $purchase, array $company): void
    {
        $this->stream($this->renderPurchaseBytes($purchase, $company), 'purchase-' . $purchase['purchase_number'] . '.pdf', false);
    }

    public function renderPurchaseBytes(array $purchase, array $company): string
    {
        return $this->render($this->buildPurchaseHtml($purchase, $company));
    }

    /** Phase 07.5 — Акт сверки (reconciliation) PDF, streamed inline. */
    public function generateReconciliation(array $recon, array $company): void
    {
        $bytes = $this->render($this->buildReconciliationHtml($recon, $company));
        $this->stream($bytes, 'akt-sverki-' . $recon['client']['id'] . '.pdf', false);
    }

    private function render(string $html): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', ROOT_DIR);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return $dompdf->output();
    }

    private function stream(string $bytes, string $filename, bool $download): void
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $filename . '"');
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $bytes;
        exit;
    }

    private function sharedStyle(): string
    {
        return '
  * { box-sizing: border-box; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #111; margin: 0; padding: 16px 18px; background: #fff; }
  .hdr3 { display: table; width: 100%; border-collapse: collapse; margin-bottom: 0; table-layout: fixed; }
  .hdr3 > div { display: table-cell; border: 1px solid #d1d5db; padding: 8px 12px; vertical-align: top; }
  .hdr3 .lbl { font-weight: bold; color: #142B25; font-size: 10px; text-transform: uppercase; margin-bottom: 2px; }
  .hdr3 .val { font-size: 13px; }
  .hdr3 .doc-cell { text-align: right; width: 34%; }
  .hdr3 .doc-cell .docnum { font-size: 19px; font-weight: bold; color: #16845B; }
  .hdr3 .doc-cell .docdate { font-size: 11px; color: #555; margin-top: 2px; }
  .meta3 { display: table; width: 100%; border-collapse: collapse; border-top: none; margin-bottom: 14px; }
  .meta3 > div { display: table-cell; border: 1px solid #d1d5db; border-top: none; padding: 6px 12px; font-size: 10.5px; color: #333; }
  table.items-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
  .items-table th { background: #f3f4f6; color: #111; padding: 6px 7px; text-align: left; border: 1px solid #d1d5db; font-size: 10.5px; }
  .items-table td { padding: 5px 7px; border: 1px solid #e5e7eb; font-size: 10.5px; }
  .items-table .col-no { width: 26px; text-align: center; }
  .totals-wrap { display: table; width: 100%; margin-top: 4px; margin-bottom: 10px; }
  .totals-wrap .spacer { display: table-cell; }
  .totals-wrap .box-cell { display: table-cell; width: 300px; }
  .totals-box { width: 100%; border-collapse: collapse; }
  .totals-box td { padding: 6px 10px; font-size: 11px; border: 1px solid #d1d5db; }
  .totals-box tr.alt td { background: #f9fafb; }
  .totals-box tr.strong td { font-weight: bold; }
  .totals-box tr.accent td { font-weight: bold; color: #16845B; }
  .totals-box tr.accent-bg td { font-weight: bold; color: #16845B; background: #f0fdf4; }
  .signature { margin-top: 44px; display: table; width: 100%; }
  .signature > div { display: table-cell; width: 50%; font-size: 10.5px; color: #333; }
  .signature .line { display: inline-block; border-bottom: 1px solid #999; min-width: 160px; }
  .notes { font-style: italic; color: #555; font-size: 10.5px; margin: 6px 0 10px; }
  .footer { margin-top: 22px; text-align: center; font-size: 9.5px; color: #888; border-top: 1px solid #e5e7eb; padding-top: 6px; }
  thead { display: table-header-group; }
';
    }

    private function buildReconciliationHtml(array $recon, array $company): string
    {
        $logoDataUri = \App\Models\Company::logoDataUri($company['logo_path'] ?? null);
        $logo = $logoDataUri ? '<img src="' . htmlspecialchars($logoDataUri, ENT_QUOTES, 'UTF-8') . '" style="height:46px; margin-bottom:6px;">' : '';

        $rows = '';
        foreach ($recon['entries'] as $e) {
            $rows .= sprintf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td style="text-align:right;">%s</td><td style="text-align:right;">%s</td><td style="text-align:right; font-weight:bold;">%s</td></tr>',
                htmlspecialchars($e['date']), htmlspecialchars($e['type']), htmlspecialchars($e['doc'] ?? ''),
                number_format((float)$e['debit'], 2), number_format((float)$e['credit'], 2), number_format((float)$e['balance'], 2)
            );
        }

        $client = $recon['client'];
        return '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body{font-family:"DejaVu Sans",sans-serif;font-size:12px;color:#111;}
            table{width:100%;border-collapse:collapse;margin-top:10px;}
            th,td{border:1px solid #d1d5db;padding:6px 8px;}
            th{background:#f3f4f6;text-align:left;}
            h2{margin:0 0 4px;}
        </style></head><body>'
            . $logo
            . '<h2>Акт сверки взаимных расчётов</h2>'
            . '<div>' . htmlspecialchars($company['name'] ?? '') . '</div>'
            . '<div>Клиент: <strong>' . htmlspecialchars($client['name']) . '</strong> ' . htmlspecialchars($client['phone'] ?? '') . '</div>'
            . '<div>Период: ' . htmlspecialchars($recon['from']) . ' — ' . htmlspecialchars($recon['to']) . '</div>'
            . '<table><thead><tr><th>Дата</th><th>Операция</th><th>Документ</th><th style="text-align:right;">Дебет</th><th style="text-align:right;">Кредит</th><th style="text-align:right;">Баланс</th></tr></thead><tbody>'
            . '<tr><td colspan="5"><strong>Остаток на начало периода</strong></td><td style="text-align:right; font-weight:bold;">' . number_format((float)$recon['opening_balance'], 2) . '</td></tr>'
            . $rows
            . '<tr><td colspan="5"><strong>Остаток на конец периода</strong></td><td style="text-align:right; font-weight:bold;">' . number_format((float)$recon['closing_balance'], 2) . '</td></tr>'
            . '</tbody></table></body></html>';
    }

    private function savePdf(string $content, string $baseName, int $companyId): ?string
    {
        try {
            $year  = date('Y');
            $month = date('m');
            $dir   = ROOT_DIR . "/storage/pdfs/{$companyId}/{$year}/{$month}";
            if (!is_dir($dir)) mkdir($dir, 0755, true);

            $filename = $baseName . '-' . time() . '.pdf';
            $path     = $dir . '/' . $filename;
            file_put_contents($path, $content);

            return "storage/pdfs/{$companyId}/{$year}/{$month}/{$filename}";
        } catch (\Throwable $e) {
            Logger::error('PDF save failed: ' . $e->getMessage());
            return null;
        }
    }

    private function qty(mixed $v): string
    {
        return rtrim(rtrim(number_format((float)$v, 3, '.', ' '), '0'), '.');
    }

    private function money(mixed $v): string
    {
        return number_format((float)$v, 2, '.', ' ');
    }

    private function buildHtml(array $invoice, array $items, array $company, ?string $orderNumber = null, ?string $agentName = null): string
    {
        $rows = '';
        $n = 0;
        foreach ($items as $item) {
            $n++;
            $rows .= sprintf(
                '<tr>
                  <td class="col-no">%d</td>
                  <td>%s</td>
                  <td style="text-align:center;">%s</td>
                  <td style="text-align:center;">%s</td>
                  <td style="text-align:right;">%s</td>
                  <td style="text-align:right; font-weight:bold;">%s</td>
                </tr>',
                $n,
                htmlspecialchars($item['product_name']),
                $this->qty($item['quantity']),
                htmlspecialchars($item['unit']),
                $this->money($item['unit_price']),
                $this->money($item['line_total'])
            );
        }

        $date       = date('d.m.Y', strtotime($invoice['invoice_date']));
        $clientInfo = $invoice['client_name'] ? htmlspecialchars($invoice['client_name']) : 'Без клиента';

        $discountRow = (float)$invoice['discount'] > 0
            ? '<tr><td><strong>Скидка</strong></td><td style="text-align:right;">-' . $this->money($invoice['discount']) . ' с.</td></tr>'
            : '';

        $termsLabel = match($invoice['payment_status'] ?? '') {
            'paid'    => 'Оплачено',
            'returned' => 'Возвращено',
            'partial' => 'Частично оплачено',
            default   => 'В долг',
        };

        $metaCells = [];
        if ($agentName) {
            $metaCells[] = '<div>Торговый представитель: <strong>' . htmlspecialchars($agentName) . '</strong></div>';
        }
        if ($orderNumber) {
            $metaCells[] = '<div style="text-align:center;"><strong>' . htmlspecialchars($orderNumber) . '</strong></div>';
        }
        $metaCells[] = '<div' . (count($metaCells) === 0 ? '' : ' style="text-align:right;"') . '>Условия оплаты: <strong>' . $termsLabel . '</strong></div>';
        $metaRow = '<div class="meta3">' . implode('', $metaCells) . '</div>';

        $notesHtml = trim((string)($invoice['notes'] ?? '')) !== ''
            ? '<div class="notes">' . htmlspecialchars((string)$invoice['notes'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</div>'
            : '';

        $style = $this->sharedStyle();
        $companyName = htmlspecialchars((string)($company['name'] ?? ''));

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>{$style}</style>
</head>
<body>
  <div class="hdr3">
    <div><div class="lbl">Продавец</div><div class="val">{$companyName}</div></div>
    <div><div class="lbl">Покупатель</div><div class="val">{$clientInfo}</div></div>
    <div class="doc-cell"><div class="docnum">№ {$invoice['invoice_number']}</div><div class="docdate">{$date}</div></div>
  </div>
  {$metaRow}

  <table class="items-table">
    <thead>
      <tr>
        <th class="col-no">№</th>
        <th>Наименование товара</th>
        <th style="text-align:center;">Кол-во</th>
        <th style="text-align:center;">Ед.</th>
        <th style="text-align:right;">Цена, с.</th>
        <th style="text-align:right;">Сумма, с.</th>
      </tr>
    </thead>
    <tbody>
      {$rows}
    </tbody>
  </table>

  <div class="totals-wrap"><div class="spacer"></div><div class="box-cell">
  <table class="totals-box">
    {$discountRow}
    <tr class="alt accent"><td>Итого</td><td style="text-align:right;">{$this->money($invoice['total'])} с.</td></tr>
    <tr><td><strong>Оплачено</strong></td><td style="text-align:right;">{$this->money($invoice['paid_amount'])} с.</td></tr>
    <tr class="accent-bg"><td>К оплате</td><td style="text-align:right;">{$this->money($invoice['debt_amount'])} с.</td></tr>
  </table>
  </div></div>

  {$notesHtml}

  <div class="signature">
    <div>Товар передал: <span class="line">&nbsp;</span></div>
    <div>Товар получил: <span class="line">&nbsp;</span></div>
  </div>

  <div class="footer">
HTML
            . self::FOOTER .
            <<<HTML2

  </div>
</body>
</html>
HTML2;
    }

    private function buildReturnHtml(array $return, array $items, array $company): string
    {
        $rows = '';
        $n = 0;
        foreach ($items as $item) {
            $n++;
            $condition = ($item['condition'] ?? 'intact') === 'damaged' ? 'Повреждён' : 'Исправен';
            $rows .= sprintf(
                '<tr>
                  <td class="col-no">%d</td>
                  <td>%s</td>
                  <td style="text-align:center;">%s</td>
                  <td style="text-align:center;">%s</td>
                  <td style="text-align:center;">%s</td>
                  <td style="text-align:right;">%s</td>
                  <td style="text-align:right; font-weight:bold;">%s</td>
                </tr>',
                $n,
                htmlspecialchars($item['product_name']),
                $this->qty($item['quantity']),
                htmlspecialchars($item['unit']),
                htmlspecialchars($condition),
                $this->money($item['unit_price']),
                $this->money($item['line_credit'])
            );
        }

        $date = date('d.m.Y', strtotime($return['return_date']));
        $sourceInvoiceNumber = htmlspecialchars((string)($return['source_invoice_number'] ?? ''));
        $clientInfo = !empty($return['client_name']) ? htmlspecialchars((string)$return['client_name']) : 'Без клиента';
        $reason = trim((string)($return['notes'] ?? ''));
        $reasonHtml = $reason !== '' ? htmlspecialchars($reason, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '—';

        $debtBefore  = $this->money($return['debt_before'] ?? 0);
        $reduction   = $this->money($return['debt_reduction'] ?? 0);
        $cashRefund  = $this->money($return['cash_refund'] ?? 0);
        $debtAfter   = $this->money($return['debt_after'] ?? 0);
        $totalCredit = $this->money($return['total_credit']);

        $style = $this->sharedStyle();
        $companyName = htmlspecialchars((string)($company['name'] ?? ''));

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>{$style}</style>
</head>
<body>
  <div class="hdr3">
    <div><div class="lbl">Продавец</div><div class="val">{$companyName}</div></div>
    <div><div class="lbl">Покупатель</div><div class="val">{$clientInfo}</div></div>
    <div class="doc-cell"><div class="docnum">ВОЗВРАТ № {$return['return_number']}</div><div class="docdate">{$date}</div></div>
  </div>
  <div class="meta3">
    <div>По накладной № <strong>{$sourceInvoiceNumber}</strong></div>
    <div style="text-align:right;">Причина: <strong>{$reasonHtml}</strong></div>
  </div>

  <table class="items-table">
    <thead>
      <tr>
        <th class="col-no">№</th>
        <th>Наименование товара</th>
        <th style="text-align:center;">Кол-во</th>
        <th style="text-align:center;">Ед.</th>
        <th style="text-align:center;">Состояние</th>
        <th style="text-align:right;">Цена, с.</th>
        <th style="text-align:right;">Сумма, с.</th>
      </tr>
    </thead>
    <tbody>
      {$rows}
    </tbody>
  </table>

  <div class="totals-wrap"><div class="spacer"></div><div class="box-cell">
  <table class="totals-box">
    <tr><td>Долг до возврата</td><td style="text-align:right;">{$debtBefore} с.</td></tr>
    <tr class="alt"><td>Сумма возврата</td><td style="text-align:right;">{$totalCredit} с.</td></tr>
    <tr><td>Уменьшение долга</td><td style="text-align:right;">{$reduction} с.</td></tr>
    <tr class="alt"><td>Возврат денег</td><td style="text-align:right;">{$cashRefund} с.</td></tr>
    <tr class="accent-bg"><td>Остаток долга</td><td style="text-align:right;">{$debtAfter} с.</td></tr>
  </table>
  </div></div>

  <div class="signature">
    <div>Товар вернул: <span class="line">&nbsp;</span></div>
    <div>Товар принял: <span class="line">&nbsp;</span></div>
  </div>

  <div class="footer">
HTML
            . self::FOOTER .
            <<<HTML2

  </div>
</body>
</html>
HTML2;
    }

    private function buildPurchaseHtml(array $purchase, array $company): string
    {
        $rows = '';
        $n = 0;
        foreach (($purchase['items'] ?? []) as $item) {
            $n++;
            $rows .= sprintf(
                '<tr>
                  <td class="col-no">%d</td>
                  <td>%s</td>
                  <td style="text-align:center;">%s</td>
                  <td style="text-align:center;">%s</td>
                  <td style="text-align:right;">%s</td>
                  <td style="text-align:right; font-weight:bold;">%s</td>
                </tr>',
                $n,
                htmlspecialchars($item['product_name']),
                $this->qty($item['quantity']),
                htmlspecialchars($item['unit']),
                $this->money($item['unit_cost']),
                $this->money($item['line_total'])
            );
        }

        $date = date('d.m.Y', strtotime($purchase['confirmed_at'] ?? $purchase['created_at']));
        $supplierName = htmlspecialchars((string)($purchase['supplier_name'] ?? ''));
        $warehouseName = htmlspecialchars((string)($purchase['warehouse_name'] ?? ''));
        $companyName = htmlspecialchars((string)($company['name'] ?? ''));

        $discountRow = (float)($purchase['discount_amount'] ?? 0) > 0
            ? '<tr><td><strong>Скидка</strong></td><td style="text-align:right;">-' . $this->money($purchase['discount_amount']) . ' с.</td></tr>'
            : '';

        $statusLabel = match($purchase['status'] ?? 'draft') {
            'cancelled' => 'Отменена',
            'confirmed' => 'Принято',
            default     => 'Черновик',
        };

        // Paid/debt come from real supplier payments allocated FIFO (FinanceService::purchasePaidDebt),
        // or from the user's own «paid on receipt» declaration — never a placeholder.
        $termsLabel = ($purchase['payment_terms'] ?? 'credit') === 'credit' ? 'В долг' : 'Оплачено при получении';
        $paidToSupplier = $this->money($purchase['paid_amount'] ?? '0');
        $debtToSupplier = $this->money($purchase['debt_amount'] ?? '0');

        $notesHtml = trim((string)($purchase['notes'] ?? '')) !== ''
            ? '<div class="notes">' . htmlspecialchars((string)$purchase['notes'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</div>'
            : '';

        $style = $this->sharedStyle();

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>{$style}</style>
</head>
<body>
  <div class="hdr3">
    <div><div class="lbl">Поставщик</div><div class="val">{$supplierName}</div></div>
    <div><div class="lbl">Покупатель</div><div class="val">{$companyName}</div></div>
    <div class="doc-cell"><div class="docnum">ЗАКУПКА № {$purchase['purchase_number']}</div><div class="docdate">{$date}</div></div>
  </div>
  <div class="meta3">
    <div>Склад: <strong>{$warehouseName}</strong></div>
    <div style="text-align:center;">Статус: <strong>{$statusLabel}</strong></div>
    <div style="text-align:right;">Условия оплаты: <strong>{$termsLabel}</strong></div>
  </div>

  <table class="items-table">
    <thead>
      <tr>
        <th class="col-no">№</th>
        <th>Наименование товара</th>
        <th style="text-align:center;">Кол-во</th>
        <th style="text-align:center;">Ед.</th>
        <th style="text-align:right;">Цена, с.</th>
        <th style="text-align:right;">Сумма, с.</th>
      </tr>
    </thead>
    <tbody>
      {$rows}
    </tbody>
  </table>

  <div class="totals-wrap"><div class="spacer"></div><div class="box-cell">
  <table class="totals-box">
    {$discountRow}
    <tr class="alt"><td>Итого закупка</td><td style="text-align:right;">{$this->money($purchase['total_amount'])} с.</td></tr>
    <tr><td><strong>Оплачено</strong></td><td style="text-align:right;">{$paidToSupplier} с.</td></tr>
    <tr class="accent-bg"><td>Долг поставщику</td><td style="text-align:right;">{$debtToSupplier} с.</td></tr>
  </table>
  </div></div>

  {$notesHtml}

  <div class="signature">
    <div>Товар передал: <span class="line">&nbsp;</span></div>
    <div>Товар принял: <span class="line">&nbsp;</span></div>
  </div>

  <div class="footer">
HTML
            . self::FOOTER .
            <<<HTML2

  </div>
</body>
</html>
HTML2;
    }
}
