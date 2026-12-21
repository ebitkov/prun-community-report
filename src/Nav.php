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
    ];

    public function __construct()
    {
        $regionItems = array_map(static fn (Region $region) => [
            'label' => $region->label(),
            'route' => 'app_report_dashboard',
            'route_parameter' => ['region' => $region->value],
        ], Region::cases());

        $this->menus['main']['reports']['items'] = $regionItems;
    }

    public function getMenu(string $menuName): array
    {
        return $this->menus[$menuName] ?? [];
    }
}
