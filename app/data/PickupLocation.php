<?php
// ============================================================
// PickupLocation (Data Access Layer, SDD_PKG_300)
// Reads and writes pickup_location (UC034). A location is deactivated, never deleted.
// ============================================================

class PickupLocation
{
    public const ACTIVE = 'Active';
    public const INACTIVE = 'Inactive';

    /** All locations, or only the Active ones (the dropdown of a vehicle request). */
    public static function findAll(bool $activeOnly = false): array
    {
        return Database::query('SELECT * FROM pickup_location' . ($activeOnly ? " WHERE status = 'Active'" : '') . ' ORDER BY status, name');
    }

    public static function findByID(int $id): ?array
    {
        return Database::queryOne('SELECT * FROM pickup_location WHERE pickup_location_id = ?', [$id]);
    }

    /** A location with this name (case-insensitive), other than $exceptID. */
    public static function findByName(string $name, int $exceptID = 0): ?array
    {
        return Database::queryOne('SELECT * FROM pickup_location WHERE name = ? AND pickup_location_id <> ?', [$name, $exceptID]);
    }

    public static function create(string $name): int
    {
        Database::execute("INSERT INTO pickup_location (name, status) VALUES (?, 'Active')", [$name]);
        return Database::lastInsertId();
    }

    public static function update(int $id, string $name): void
    {
        Database::execute('UPDATE pickup_location SET name = ? WHERE pickup_location_id = ?', [$name, $id]);
    }

    public static function setStatus(int $id, string $status): void
    {
        Database::execute('UPDATE pickup_location SET status = ? WHERE pickup_location_id = ?', [$status, $id]);
    }
}
