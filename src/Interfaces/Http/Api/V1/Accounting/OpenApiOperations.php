<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Accounting;

use Shared\Api\OpenApi\Operation;

/** OpenAPI operations for /api/v1/accounting/*. */
final class OpenApiOperations
{
    /** @return list<Operation> */
    public static function all(): array
    {
        $tags = ['Accounting'];
        $read = 'accounting:read';
        $write = 'accounting:write';
        $list = static fn (string $path, string $id, string $summary, array $params = []): Operation => new Operation(
            'GET', '/accounting/'.$path, $id, $summary, $tags, $read,
            array_map(static fn (string $p): array => ['name' => $p, 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']], $params),
            paginated: true,
        );
        $line = ['type' => 'object', 'required' => ['account_code'], 'properties' => [
            'account_code' => ['type' => 'string'], 'debit_minor' => ['type' => 'integer', 'minimum' => 0],
            'credit_minor' => ['type' => 'integer', 'minimum' => 0], 'project_id' => ['type' => ['integer', 'null']],
            'member_id' => ['type' => ['integer', 'null']], 'memo' => ['type' => ['string', 'null']],
        ]];

        return [
            $list('entries', 'listLedgerEntries', 'List posted journal entries', ['journal', 'source_type', 'from', 'to']),
            $list('accounts', 'listLedgerAccounts', 'List the active chart of accounts'),
            $list('documents', 'listLedgerDocuments', 'List invoices and receipts', ['kind']),
            $list('statement-lines', 'listStatementLines', 'List imported statement lines', ['source', 'unmatched']),
            $list('budgets', 'listBudgets', 'List budgets', ['year']),
            $list('periods', 'listFiscalPeriods', 'List fiscal periods'),
            $list('audit', 'listFinanceAudit', 'Finance audit trail'),
            new Operation('GET', '/accounting/entries/{id}', 'getLedgerEntry', 'Get a journal entry with its lines', $tags, $read,
                responses: [200 => ['description' => 'The entry'], 404 => ['description' => 'Not found']]),
            new Operation('GET', '/accounting/reports/{report}', 'getFinanceReport',
                'Finance report: trial-balance, general-ledger, income-statement, balance-sheet, cash-position, projects, budget-vs-actual', $tags, $read, [
                    ['name' => 'from', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'format' => 'date']],
                    ['name' => 'to', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'format' => 'date']],
                    ['name' => 'account', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']],
                    ['name' => 'year', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer']],
                    ['name' => 'format', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'enum' => ['json', 'csv']]],
                ]),
            new Operation('GET', '/accounting/exports/sage', 'exportSageJournal', 'Journal export (CSV, Sage import layout)', $tags, $read, [
                ['name' => 'from', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'date']],
                ['name' => 'to', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'date']],
            ]),
            new Operation('POST', '/accounting/entries', 'postLedgerEntry', 'Post a manual balanced entry', $tags, $write, requestSchema: [
                'type' => 'object', 'required' => ['journal', 'date', 'description', 'lines'], 'properties' => [
                    'journal' => ['type' => 'string'], 'date' => ['type' => 'string', 'format' => 'date'], 'description' => ['type' => 'string'],
                    'reference' => ['type' => 'string'], 'currency' => ['type' => 'string'], 'lines' => ['type' => 'array', 'minItems' => 2, 'items' => $line],
                ],
            ], responses: [201 => ['description' => 'Posted']]),
            new Operation('POST', '/accounting/entries/{id}/reverse', 'reverseLedgerEntry', 'Reverse a posted entry', $tags, $write,
                requestSchema: ['type' => 'object', 'required' => ['reason'], 'properties' => ['reason' => ['type' => 'string']]],
                responses: [201 => ['description' => 'Reversal posted'], 409 => ['description' => 'Already reversed']]),
            new Operation('POST', '/accounting/periods/close', 'closeFiscalPeriod', 'Close a month (or a whole year without month)', $tags, $write,
                requestSchema: ['type' => 'object', 'required' => ['year'], 'properties' => ['year' => ['type' => 'integer'], 'month' => ['type' => 'integer']]]),
            new Operation('POST', '/accounting/statements', 'importStatement', 'Import a bank / MTN / Orange statement CSV and auto-reconcile', $tags, $write,
                requestSchema: ['type' => 'object', 'required' => ['source'], 'properties' => ['source' => ['type' => 'string', 'enum' => ['bank', 'mtn', 'orange']], 'csv' => ['type' => 'string']]],
                responses: [201 => ['description' => 'Imported']]),
            new Operation('POST', '/accounting/statements/reconcile', 'reconcileStatement', 'Auto-match, or match one statement line to a ledger line', $tags, $write,
                requestSchema: ['type' => 'object', 'required' => ['source'], 'properties' => ['source' => ['type' => 'string'], 'statement_line_id' => ['type' => 'integer'], 'ledger_line_id' => ['type' => 'integer']]]),
            new Operation('PUT', '/accounting/budgets', 'setBudget', 'Create or replace a budget', $tags, $write,
                requestSchema: ['type' => 'object', 'required' => ['year', 'label', 'amount_minor'], 'properties' => [
                    'year' => ['type' => 'integer'], 'label' => ['type' => 'string'], 'amount_minor' => ['type' => 'integer'],
                    'account_code' => ['type' => 'string'], 'project_id' => ['type' => 'integer'], 'currency' => ['type' => 'string'],
                ]]),
            new Operation('PUT', '/accounting/accounts', 'saveLedgerAccount', 'Add, rename or (de)activate an account', $tags, $write,
                requestSchema: ['type' => 'object', 'required' => ['code', 'name'], 'properties' => ['code' => ['type' => 'string'], 'name' => ['type' => 'string'], 'is_active' => ['type' => 'boolean']]]),
        ];
    }
}
