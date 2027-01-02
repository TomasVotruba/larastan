<?php

declare(strict_types=1);

namespace Larastan\Larastan\SQL;

use iamcal\SQLParserSyntaxException;
use PHPStan\DependencyInjection\NonAutowiredService;

use function array_filter;
use function array_key_exists;
use function array_values;
use function is_array;
use function is_bool;
use function is_string;
use function max;

#[NonAutowiredService(name: 'iamcalSqlParser')]
final class IamcalSqlParser implements SqlParser
{
    /** @inheritDoc */
    public function parseTables(string $sql): array
    {
        $parser                      = new SchemaDumpParser();
        $parser->throw_on_bad_syntax = true; // @phpcs:ignore

        try {
            $tableDefinitions = $parser->parse($sql);
        } catch (SQLParserSyntaxException $exception) {
            throw SqlParserFailure::create('Failed to parse SQL schema with iamcal/sql-parser.', $exception);
        }

        $tables = [];

        foreach ($tableDefinitions as $definition) {
            $tableName = $definition['name'] ?? null;

            if (! is_string($tableName)) {
                continue;
            }

            $fields = $definition['fields'] ?? null;

            if (! is_array($fields)) {
                continue;
            }

            $columns = [];

            foreach ($fields as $field) {
                if (! is_array($field)) {
                    continue;
                }

                $fieldName = $field['name'] ?? null;

                if (! is_string($fieldName)) {
                    continue;
                }

                $fieldType = $field['type'] ?? null;

                if (! is_string($fieldType)) {
                    continue;
                }

                $columns[] = new ColumnDefinition(
                    $fieldName,
                    $fieldType,
                    $this->resolveTypeOptions($field),
                    $this->resolveNullable($field),
                    $this->resolveValues($field),
                );
            }

            $tables[] = new TableDefinition($tableName, $columns);
        }

        return $tables;
    }

    /**
     * @param mixed[] $field
     *
     * @return list<lowercase-string>
     */
    private function resolveTypeOptions(array $field): array
    {
        $result = [];

        if (array_key_exists('unsigned', $field) && $field['unsigned']) {
            $result[] = 'unsigned';
        }

        return $result;
    }

    /**
     * @param mixed[] $field
     *
     * @return list<string>
     */
    private function resolveValues(array $field): array
    {
        $values = $field['values'] ?? null;

        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }

    /** @param mixed[] $field */
    private function resolveNullable(array $field): bool
    {
        $nullable = $field['null'] ?? null;

        if (is_bool($nullable)) {
            return $nullable;
        }

        // The parser looks for NOT NULL only right after the type. PostgreSQL and SQLite
        // dumps write it after DEFAULT, CHECK or PRIMARY KEY. The opening parenthesis of
        // a DEFAULT expression is already consumed, so the depth cannot go below zero.
        $depth  = 0;
        $tokens = $field['more'] ?? null;

        foreach (is_array($tokens) ? $tokens : [] as $token) {
            if ($token === '(') {
                $depth++;
            } elseif ($token === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($token === 'NOT NULL' && $depth === 0) {
                return false;
            }
        }

        // Columns are nullable unless NOT NULL is present; SHOW CREATE TABLE
        // omits the NULL keyword for nullable columns, so the parser sets no flag.
        return true;
    }
}
