<?php

return [

    'maximum_beneficiaries' => 5,

    'relationships' => [
        'spouse' => 'Spouse',
        'child' => 'Child',
        'father' => 'Father',
        'mother' => 'Mother',
        'brother' => 'Brother',
        'sister' => 'Sister',
        'grandparent' => 'Grandparent',
        'grandchild' => 'Grandchild',
        'guardian' => 'Guardian',
        'relative' => 'Other Relative',
        'friend' => 'Friend',
        'other' => 'Other',
    ],

    'declaration_version' => '1.0',

    'declaration' => 'I confirm that the beneficiary '
        . 'information provided is accurate to the best '
        . 'of my knowledge. I understand that this nomination '
        . 'replaces my previous nomination and does not '
        . 'authorize any person to access, operate or withdraw '
        . 'funds from my account during my lifetime. '
        . 'Any claim following my death shall be subject '
        . 'to applicable law, the relevant savings agreement '
        . 'and EasySaveGH verification procedures. '
        . 'I confirm that I am permitted to provide the '
        . 'personal information of the persons nominated.',

];
