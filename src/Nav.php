<?php

namespace App;

final class Nav
{
    public array $menus = [
        'main' => [
            'top' => [
                'items' => [
                    [
                        'label' => 'Dashboard',
                        'route' => 'app_home',
                    ],
                ]
            ],
            'reports' => [
                'label' => 'Monthly Economic Reports',
                'items' => [], // one per Region, see __construct()
            ],
        ],
        'report' => [
            'top' => [
                'items' => [
                    [
                        'label' => 'Dashboard',
                        'route' => 'app_home',
                    ],
                ]
            ],
            'anchors' => [
                'label' => 'Regional Report',
                'items' => [
                    [
                        'label' => 'Planets',
                        'anchor' => 'planets',
                    ],
                    [
                        'label' => 'Demography',
                        'anchor' => 'demography',
                    ],
                    [
                        'label' => 'Workforce Costs',
                        'anchor' => 'workforce-costs',
                    ]
                ],
            ],
            'other_reports' => [
                'label' => 'Other Regions',
                'items' => [], // one per Region, see __construct()
            ]
        ],
    ];

    public function __construct()
    {
        $regionItems = array_map(static fn (Region $region) => [
            'label' => $region->label(),
            'route' => 'app_report_dashboard',
            'route_parameter' => ['region' => $region->value],
        ], Region::cases());

        $this->menus['main']['reports']['items'] = $regionItems;
        $this->menus['report']['other_reports']['items'] = $regionItems;
    }

    public function getMenu(string $menuName): array
    {
        return $this->menus[$menuName] ?? [];
    }
}
