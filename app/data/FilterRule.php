<?php
// ============================================================
// FilterRule (Data Access Layer)
// Reads the Stage 1 rules of UC009 from table `filter_rule`. Rule = fact + operator + value; when the condition is TRUE
// the driver is REMOVED. The RuleEngine (Domain Layer) evaluates them.
// ============================================================

class FilterRule
{
    /** The active rules, in the order they are executed (sequence_no). */
    public static function findActive(): array
    {
        return Database::query('SELECT * FROM filter_rule WHERE is_active = 1 ORDER BY sequence_no, rule_id');
    }

    public static function findAll(): array
    {
        return Database::query('SELECT * FROM filter_rule ORDER BY sequence_no, rule_id');
    }
}
