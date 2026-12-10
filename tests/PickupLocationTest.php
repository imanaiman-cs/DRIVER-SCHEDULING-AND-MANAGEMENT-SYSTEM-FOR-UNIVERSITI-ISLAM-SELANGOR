<?php
// UC034 Manage Pickup Location: add, update, deactivate, never delete; Administrative Assistant only.
$aa = ['role' => User::AA];
return [
    'UC034A adds an Active pickup location' => function () use ($aa) {
        $c = new PickupLocationController();
        $r = $c->addLocation($aa, '  Test   Gate  ');
        assert_true($r['ok'], 'added');
        $row = PickupLocation::findByName('Test Gate');
        assert_same('Active', $row['status']);
    },
    'UC034A refuses an empty name and a duplicate' => function () use ($aa) {
        $c = new PickupLocationController();
        assert_true(!$c->addLocation($aa, '   ')['ok']);
        assert_true(!$c->addLocation($aa, 'Library')['ok'], 'Library already exists');
    },
    'UC034C updates the name but not to an existing one' => function () use ($aa) {
        $c = new PickupLocationController();
        $c->addLocation($aa, 'Temp Spot');
        $id = (int)PickupLocation::findByName('Temp Spot')['pickup_location_id'];
        assert_true($c->updateLocation($aa, $id, 'Temp Spot 2')['ok']);
        assert_true(!$c->updateLocation($aa, $id, 'Library')['ok']);
        assert_true($c->updateLocation($aa, $id, 'Temp Spot 2')['ok'], 'its own name is allowed');
    },
    'UC034D deactivates, keeps the row, and hides it from the request dropdown' => function () use ($aa) {
        $c = new PickupLocationController();
        $c->addLocation($aa, 'Closing Gate');
        $id = (int)PickupLocation::findByName('Closing Gate')['pickup_location_id'];
        assert_true($c->setActive($aa, $id, false)['ok']);
        assert_same('Inactive', PickupLocation::findByID($id)['status']);
        assert_true(!in_array($id, array_map('intval', array_column(PickupLocation::findAll(true), 'pickup_location_id')), true));
        assert_true(in_array($id, array_map('intval', array_column(PickupLocation::findAll(false), 'pickup_location_id')), true), 'never deleted');
    },
    'UC034 is for the Administrative Assistant only' => function () {
        $c = new PickupLocationController();
        assert_true(!$c->addLocation(['role' => User::HOA], 'X')['ok']);
        assert_true(!$c->addLocation(['role' => User::STAFF], 'X')['ok']);
    },
];
