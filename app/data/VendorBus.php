<?php
// ============================================================
// VendorBus (Data Access Layer, SDD_PKG_300) - table `vendor_bus`: a bus hired from a vendor, with its driver and the
// copies of the grant, permit and driver licence (PDF, JPG or PNG, up to 5 MB each, stored in uploads/documents).
// A task with a vendor bus has vendor_bus_id and no UIS vehicle or driver.
// ============================================================

class VendorBus
{
    private const SELECT = 'SELECT b.*, v.name AS vendor_name, v.location AS vendor_location, v.phone_no AS vendor_phone FROM vendor_bus b JOIN vendor v ON v.vendor_id = b.vendor_id';

    public static function findAll(): array
    {
        return Database::query(self::SELECT . ' ORDER BY v.name, b.plate_no');
    }

    public static function findByID(int $id): ?array
    {
        return Database::queryOne(self::SELECT . ' WHERE b.vendor_bus_id = ?', [$id]);
    }

    /** Inserts the bus. $d: vendor_id, plate_no, grant_copy_path, permit_copy_path, driver_name, driver_ic, driver_phone, licence_copy_path. */
    public static function create(array $d): int
    {
        Database::execute('INSERT INTO vendor_bus (vendor_id, plate_no, grant_copy_path, permit_copy_path, driver_name, driver_ic, driver_phone, licence_copy_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$d['vendor_id'], $d['plate_no'], $d['grant_copy_path'], $d['permit_copy_path'], $d['driver_name'], $d['driver_ic'], $d['driver_phone'], $d['licence_copy_path']]);
        return Database::lastInsertId();
    }
}
