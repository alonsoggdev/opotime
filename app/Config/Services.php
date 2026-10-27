<?php

namespace Config;

use CodeIgniter\Config\BaseService;
use App\HTTP\Request as AppRequest;
use CodeIgniter\HTTP\UserAgent;

/**
 * Services Configuration file.
 *
 * Services are simply other classes/libraries that the system uses
 * to do its job. This is used by CodeIgniter to allow the core of the
 * framework to be swapped out easily without affecting the usage within
 * the rest of your application.
 *
 * This file holds any application-specific services, or service overrides
 * that you might need. An example has been included with the general
 * method format you should use for your service methods. For more examples,
 * see the core Services file at system/Config/Services.php.
 */
class Services extends BaseService
{
    public static function access(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('access');
        }

        return new \App\Services\AccessService();
    }

    public static function testScoring(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('testScoring');
        }

        return new \App\Services\TestScoringService();
    }

    public static function process(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('process');
        }

        return new \App\Services\ProcessService();
    }

    /*
     * public static function example($getShared = true)
     * {
     *     if ($getShared) {
     *         return static::getSharedInstance('example');
     *     }
     *
     *     return new \CodeIgniter\Example();
     * }
     */
    public static function incomingrequest(?App $config = null, bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('request', $config);
        }

        $config ??= config(App::class);

        return new AppRequest(
            $config,
            static::get('uri'),
            'php://input',
            new UserAgent(),
        );
    }
}
