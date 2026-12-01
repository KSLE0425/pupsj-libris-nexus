<?php

return [
    // Reservation pick-up time is an admin setting now (see App\Services\ReservationSettings).

    'damage_levels' => [
        1 => ['label' => 'Warning', 'default_amount' => 50.00],
        2 => ['label' => 'Scratches', 'default_amount' => 200.00],
        3 => ['label' => 'Severe damage', 'default_amount' => 500.00],
        4 => ['label' => 'Condemn / lost / destroyed', 'default_amount' => 1500.00],
    ],
];
