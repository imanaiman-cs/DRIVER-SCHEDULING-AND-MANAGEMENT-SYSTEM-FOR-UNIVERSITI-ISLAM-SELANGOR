<?php
// ============================================================
// PickupLocationController (Domain Layer, SDD_PKG_200)
// UC034 Manage Pickup Location (Administrative Assistant only):
//   UC034A add, UC034B view, UC034C update, UC034D deactivate (status Inactive, never deleted).
// ============================================================

class PickupLocationController
{
    /** UC034B */
    public function listLocations(bool $activeOnly = false): array { return PickupLocation::findAll($activeOnly); }

    /** The name checked for length and for a duplicate; returns [name, error]. */
    private function checkName(string $raw, int $exceptID = 0): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $raw));
        if ($name === '') { return [$name, 'Enter the pickup location name.']; }
        if (mb_strlen($name) > 150) { return [$name, 'The name can be up to 150 characters.']; }
        if (PickupLocation::findByName($name, $exceptID)) { return [$name, 'This pickup location already exists.']; }
        return [$name, null];
    }

    /** UC034A: adds an Active location. */
    public function addLocation(array $user, string $name): array
    {
        if (($user['role'] ?? '') !== User::AA) { return ['ok' => false, 'message' => 'Only the Administrative Assistant can manage pickup locations.']; }
        [$name, $err] = $this->checkName($name);
        if ($err) { return ['ok' => false, 'message' => $err, 'errors' => ['name' => $err]]; }
        PickupLocation::create($name);
        return ['ok' => true, 'message' => 'The pickup location was added.'];
    }

    /** UC034C: changes the name. */
    public function updateLocation(array $user, int $id, string $name): array
    {
        if (($user['role'] ?? '') !== User::AA) { return ['ok' => false, 'message' => 'Only the Administrative Assistant can manage pickup locations.']; }
        if (!PickupLocation::findByID($id)) { return ['ok' => false, 'message' => 'The pickup location was not found.']; }
        [$name, $err] = $this->checkName($name, $id);
        if ($err) { return ['ok' => false, 'message' => $err, 'errors' => ['name' => $err]]; }
        PickupLocation::update($id, $name);
        return ['ok' => true, 'message' => 'The pickup location was updated.'];
    }

    /** UC034D: sets the status to Inactive (the location stays in old requests) or back to Active. */
    public function setActive(array $user, int $id, bool $active): array
    {
        if (($user['role'] ?? '') !== User::AA) { return ['ok' => false, 'message' => 'Only the Administrative Assistant can manage pickup locations.']; }
        if (!PickupLocation::findByID($id)) { return ['ok' => false, 'message' => 'The pickup location was not found.']; }
        PickupLocation::setStatus($id, $active ? PickupLocation::ACTIVE : PickupLocation::INACTIVE);
        return ['ok' => true, 'message' => $active ? 'The pickup location is active again.' : 'The pickup location was deactivated. It is no longer offered in new requests.'];
    }
}
