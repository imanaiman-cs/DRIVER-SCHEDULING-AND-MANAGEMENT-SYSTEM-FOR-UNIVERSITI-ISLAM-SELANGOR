<?php
// ============================================================
// RuleEngine (Domain Layer)
// Data-driven rule engine of UC009 stage 1. The rules are rows of table filter_rule (fact, operator, value).
//   - loads the active rules ordered by sequence_no
//   - evaluates each one against the facts built by FactBuilder
//   - the first rule whose condition is TRUE removes the driver; the removal is logged (rule and driver)
//   - a fact or operator that is not in the allowed lists is rejected (InvalidArgumentException)
// ============================================================

class RuleEngine
{
    public const OPERATORS = ['=', '!=', '<', '<=', '>', '>=', 'IN', 'NOT IN'];

    private FactBuilder $facts;
    private array $log = [];
    private ?array $batchWarnings = null;
    private ?array $batchRules = null;   // set while one recommendation / filter run is going: the rules are read once, not once per driver

    public function __construct(?FactBuilder $facts = null)
    {
        $this->facts = $facts ?? new FactBuilder();
    }

    /** The active rules in execution order; a rule with an unknown fact or operator is rejected. */
    public function loadRules(): array
    {
        $rules = FilterRule::findActive();
        foreach ($rules as $r) { $this->validate($r); }
        return $rules;
    }

    private function validate(array $rule): void
    {
        if (!in_array($rule['fact'], FactBuilder::FACTS, true)) { throw new InvalidArgumentException("Rule {$rule['rule_code']}: unknown fact '{$rule['fact']}'"); }
        if (!in_array($rule['operator'], self::OPERATORS, true)) { throw new InvalidArgumentException("Rule {$rule['rule_code']}: unknown operator '{$rule['operator']}'"); }
    }

    /** '1,2' -> list, 'true' -> true, '3' -> 3, otherwise the text. */
    private function parse(string $v): string|int|float|bool
    {
        $v = trim($v);
        if (strcasecmp($v, 'true') === 0) { return true; }
        if (strcasecmp($v, 'false') === 0) { return false; }
        return is_numeric($v) ? $v + 0 : $v;
    }

    /** Is "$actual $operator $value" TRUE? */
    public function compare(string|bool|int|float $actual, string $operator, string $value): bool
    {
        if (!in_array($operator, self::OPERATORS, true)) { throw new InvalidArgumentException("Unknown operator '$operator'"); }
        if ($operator === 'IN' || $operator === 'NOT IN') {
            $in = in_array($actual, array_map(fn($x) => $this->parse($x), explode(',', $value)), false);
            return $operator === 'IN' ? $in : !$in;
        }
        $b = $this->parse($value);
        if (is_bool($actual) || is_bool($b)) { $a = (bool)$actual; $b = (bool)$b; } else { $a = $actual; }
        return match ($operator) {
            '=' => $a == $b, '!=' => $a != $b, '<' => $a < $b, '<=' => $a <= $b, '>' => $a > $b, '>=' => $a >= $b,
        };
    }

    /**
     * The first rule (by sequence_no) whose condition is TRUE for the driver, or null when the driver stays.
     * $ctx: licence, start, end, except_task, except_request. $skipFacts: facts whose rules are not applied
     * (Select Management Driver skips driver.driver_category, because it picks a Management driver on purpose).
     */
    public function firstRemovingRule(array $driver, array $ctx, array $skipFacts = []): ?array
    {
        foreach ($this->batchRules ?? $this->loadRules() as $r) {
            if (in_array($r['fact'], $skipFacts, true)) { continue; }
            if ($this->compare($this->facts->fact($r['fact'], $driver, $ctx), $r['operator'], $r['value'])) {
                $this->record($driver, $r, $ctx);
                return $r;
            }
        }
        return null;
    }

    /**
     * The warning rules (type 'warning') whose condition is TRUE for the driver, in sequence_no order. A warning never removes the driver
     * and has no effect on the score; it is only shown to the Administrative Assistant.
     * @return array[] the rows of filter_rule
     */
    public function warnings(array $driver, array $ctx): array
    {
        $out = [];
        foreach ($this->batchWarnings ?? $this->loadWarnings() as $r) {
            if ($this->compare($this->facts->fact($r['fact'], $driver, $ctx), $r['operator'], $r['value'])) { $out[] = $r; }
        }
        return $out;
    }

    /** The active warning rules; a rule with an unknown fact or operator is rejected. */
    public function loadWarnings(): array
    {
        $rules = FilterRule::findActive('warning');
        foreach ($rules as $r) { $this->validate($r); }
        return $rules;
    }

    /** Reads the rules once for a run over many drivers; call endBatch() afterwards. */
    public function beginBatch(): void { $this->batchRules = $this->loadRules(); $this->batchWarnings = $this->loadWarnings(); }
    public function endBatch(): void { $this->batchRules = null; $this->batchWarnings = null; }

    /** @return array{eligible: array, removed: array} drivers that stay, and driver_id => the rule that removed each. */
    public function filter(array $drivers, array $ctx, array $skipFacts = []): array
    {
        $eligible = []; $removed = [];
        $this->beginBatch();
        try {
            foreach ($drivers as $d) {
                $rule = $this->firstRemovingRule($d, $ctx, $skipFacts);
                if ($rule) { $removed[(int)$d['driver_id']] = $rule; } else { $eligible[] = $d; }
            }
        } finally { $this->endBatch(); }
        return ['eligible' => $eligible, 'removed' => $removed];
    }

    /** What the engine removed since it was created: one entry per removal. */
    public function getLog(): array { return $this->log; }

    private function record(array $driver, array $rule, array $ctx): void
    {
        $entry = ['time' => date('Y-m-d H:i:s'), 'driver_id' => (int)$driver['driver_id'], 'rule_code' => $rule['rule_code'],
                  'trip' => ($ctx['start'] ?? '') . ' - ' . ($ctx['end'] ?? '')];
        $this->log[] = $entry;
        $dir = dirname(__DIR__, 2) . '/logs';
        if (!Database::$testMode && is_dir($dir)) {
            @file_put_contents($dir . '/rule_engine.log', "[{$entry['time']}] driver {$entry['driver_id']} removed by {$entry['rule_code']} (trip {$entry['trip']})\n", FILE_APPEND | LOCK_EX);
        }
    }
}
