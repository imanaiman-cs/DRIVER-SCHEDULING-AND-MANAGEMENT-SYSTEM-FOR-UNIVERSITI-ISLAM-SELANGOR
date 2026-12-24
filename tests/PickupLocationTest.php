<?php
// UC034 Manage Pickup Location (VehicleController): add, update, deactivate, never delete; Administrative Assistant and Head of Admin only.
$aa = ['role' => User::AA];
return [
    'UC034A adds an Active pickup location' => function () use ($aa) {
        $c = new VehicleController();
        $r = $c->addLocation($aa, '  Test   Gate  ');
        assert_true($r['ok'], 'added');
        $row = PickupLocation::findByName('Test Gate');
        assert_same('Active', $row['status']);
    },
    'UC034A refuses an empty name and a duplicate' => function () use ($aa) {
        $c = new VehicleController();
        assert_true(!$c->addLocation($aa, '   ')['ok']);
        assert_true(!$c->addLocation($aa, 'Library')['ok'], 'Library already exists');
    },
    'UC034C updates the name but not to an existing one' => function () use ($aa) {
        $c = new VehicleController();
        $c->addLocation($aa, 'Temp Spot');
        $id = (int)PickupLocation::findByName('Temp Spot')['pickup_location_id'];
        assert_true($c->updateLocation($aa, $id, 'Temp Spot 2')['ok']);
        assert_true(!$c->updateLocation($aa, $id, 'Library')['ok']);
        assert_true($c->updateLocation($aa, $id, 'Temp Spot 2')['ok'], 'its own name is allowed');
    },
    'UC034D deactivates, keeps the row, and hides it from the request dropdown' => function () use ($aa) {
        $c = new VehicleController();
        $c->addLocation($aa, 'Closing Gate');
        $id = (int)PickupLocation::findByName('Closing Gate')['pickup_location_id'];
        assert_true($c->deactivateLocation($aa, $id)['ok']);
        assert_same('Inactive', PickupLocation::findByID($id)['status']);
        assert_true(!in_array($id, array_map('intval', array_column($c->listLocations(true), 'pickup_location_id')), true));
        assert_true(in_array($id, array_map('intval', array_column($c->listLocations(false), 'pickup_location_id')), true), 'never deleted');
    },
    'UC034 is for the Administrative Assistant and the Head of Admin only' => function () {
        $c = new VehicleController();
        $hoaName = 'HOA Test Gate ' . uniqid();
        assert_true($c->addLocation(['role' => User::HOA], $hoaName)['ok'], 'the Head of Admin can do all AA use cases');
        assert_true(!$c->addLocation(['role' => User::STAFF], 'X')['ok']);
        assert_true(!class_exists('PickupLocationController'), 'PickupLocationController merged into VehicleController');
    },
];
