<?php

namespace Tpay\OriginApi\Reports;

use Tpay\OriginApi\TransactionApi;
use Tpay\OriginApi\Utilities\TException;

class BasicReports extends TransactionApi
{
    const CSV_SEPARATOR = ';';
    const CSV_EOL = "\n";

    /**
     * Get transactions report
     *
     * @param string      $fromDate start date in format YYYY-MM-DD
     * @param bool|string $toDate   end date in format YYYY-MM-DD
     * @param bool        $raw      decide if return raw CSV format or array formatted report
     *
     * @return array
     */
    public function report($fromDate, $toDate = false, $raw = true)
    {
        $url = $this->apiURL.$this->trApiKey.'/transaction/report';
        $postData = [
            'from_date' => $fromDate,
        ];

        if (false !== $toDate) {
            $postData['to_date'] = $toDate;
        }

        $response = $this->requests($url, $postData);

        $this->checkError($response);
        $rawReport = isset($response[static::REPORT]) && is_string($response[static::REPORT])
            ? base64_decode($response[static::REPORT])
            : '';
        $response[static::REPORT] = is_string($rawReport) ? $rawReport : '';
        if (false === $raw) {
            $response = $this->associateReportArray($response);
        }

        return $response;
    }

    public function transactionRefundStatus()
    {
        $url = $this->apiURL.$this->trApiKey.'/chargeback/status';
        if (!is_string($this->transactionID)) {
            throw new TException('Assign transaction title first!');
        }
        $postData = [
            'title' => $this->transactionID,
        ];
        $response = $this->requests($url, $postData);
        $this->checkError($response);

        return $response;
    }

    /**
     * @param array $response
     *
     * @return null|array
     */
    private function associateReportArray($response)
    {
        if (!isset($response['report']) || !is_string($response['report']) || '' === trim($response['report'])) {
            return null;
        }

        $reportCsvRows = $this->parseCsvRows($response['report']);
        $reportCsvRows = $this->removeCsvHeader($reportCsvRows);

        if (count($reportCsvRows) < 2) {
            return null;
        }

        $columnNames = $this->removeLineCounterColumn((array) array_shift($reportCsvRows));
        while (!empty($columnNames) && '' === trim((string) end($columnNames))) {
            array_pop($columnNames);
        }
        $columnCount = count($columnNames);
        if (0 === $columnCount) {
            return null;
        }

        $result = [];
        foreach ($reportCsvRows as $rowValues) {
            if (!is_array($rowValues) || [null] === $rowValues || [] === $rowValues) {
                continue;
            }
            if (1 === count($rowValues) && '' === trim((string) $rowValues[0])) {
                continue;
            }

            $values = $this->removeLineCounterColumn($rowValues);
            $valueCount = count($values);
            if (0 === $valueCount) {
                continue;
            }
            if ($valueCount > $columnCount) {
                // Trim trailing empty cells produced by a trailing semicolon, or skip malformed summary lines
                while (count($values) > $columnCount && '' === trim((string) end($values))) {
                    array_pop($values);
                }
            }
            if (count($values) < $columnCount) {
                $values = array_pad($values, $columnCount, '');
            } elseif (count($values) > $columnCount) {
                $values = array_slice($values, 0, $columnCount);
            }

            $combined = array_combine($columnNames, $values);
            if (is_array($combined)) {
                $result[] = $combined;
            }
        }

        return $result;
    }

    /**
     * Parse RFC-4180 CSV content (including quoted multi-line fields) into an array of row arrays.
     *
     * @param string $csvContent
     *
     * @return array<int, array<int, null|string>>
     */
    private function parseCsvRows($csvContent)
    {
        $normalized = preg_replace('/^\xEF\xBB\xBF/', '', $csvContent);
        $normalized = is_string($normalized) ? str_replace("\r\n", "\n", $normalized) : $csvContent;
        $stream = @fopen('php://temp', 'r+');
        if (false === $stream) {
            $lines = explode(self::CSV_EOL, $normalized);
            $rows = [];
            foreach ($lines as $line) {
                $rows[] = $this->csvLineToArray($line);
            }

            return $rows;
        }

        fwrite($stream, $normalized);
        rewind($stream);

        $rows = [];
        while (false !== ($row = fgetcsv($stream, 0, self::CSV_SEPARATOR, '"', '\\'))) {
            if (false !== $row) {
                $rows[] = $row;
            }
        }
        fclose($stream);

        return $rows;
    }

    /** @return array */
    private function removeCsvHeader(array $reportCsvLines)
    {
        return array_slice($reportCsvLines, 2);
    }

    /** @return array */
    private function removeLineCounterColumn(array $values)
    {
        return array_slice($values, 1);
    }

    /**
     * @param string $csvLine
     *
     * @return array
     */
    private function csvLineToArray($csvLine)
    {
        return str_getcsv($csvLine, self::CSV_SEPARATOR);
    }
}
