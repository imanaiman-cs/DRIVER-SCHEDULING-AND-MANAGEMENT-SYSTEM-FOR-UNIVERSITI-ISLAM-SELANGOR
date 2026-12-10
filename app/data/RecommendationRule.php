<?php
// ============================================================
// RecommendationRule (Data Access Layer)
// The IF-THEN rules of UC009 stage 1, stored in table `recommendation_rule`. The RuleEngine reads the Active rules in
// sort_order and removes every driver that meets an IF condition.
// ============================================================

class RecommendationRule
{
    /** The Active rules, in the order they are applied. */
    public static function findActive(): array
    {
        return Database::query("SELECT * FROM recommendation_rule WHERE status = 'Active' ORDER BY sort_order, rule_id");
    }

    public static function findAll(): array
    {
        return Database::query('SELECT * FROM recommendation_rule ORDER BY sort_order, rule_id');
    }
}
