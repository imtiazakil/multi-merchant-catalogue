<?php

use Composer\InstalledVersions;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Written in PHP (instead of YAML) so the same config works with DoctrineBundle 2.x
 * (Symfony 7.4) and DoctrineBundle 3.x (Symfony 8): Composer installs the newest
 * versions that have no known security advisories, and a few ORM options only
 * exist in 2.x.
 */
return static function (ContainerConfigurator $container): void {
    $orm = [
        'naming_strategy' => 'doctrine.orm.naming_strategy.underscore_number_aware',
        'mappings' => [
            'App' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => '%kernel.project_dir%/src/Entity',
                'prefix' => 'App\Entity',
                'alias' => 'App',
            ],
        ],
    ];

    $bundleVersion = InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '3.0.0';
    if (version_compare($bundleVersion, '3.0.0', '<')) {
        $orm['enable_lazy_ghost_objects'] = true;
        $orm['report_fields_where_declared'] = true;
        $orm['controller_resolver'] = ['auto_mapping' => false];
    }

    $container->extension('doctrine', [
        'dbal' => ['url' => '%env(resolve:DATABASE_URL)%'],
        'orm' => $orm,
    ]);

    if ('test' === $container->env()) {
        // Tests run against a separate real PostgreSQL database: catalogue_test
        $container->extension('doctrine', [
            'dbal' => ['dbname_suffix' => '_test%env(default::TEST_TOKEN)%'],
        ]);
    }
};
