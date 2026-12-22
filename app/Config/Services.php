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

    public static function questions(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('questions');
        }

        return new \App\Services\QuestionService();
    }

    public static function tests(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('tests');
        }

        return new \App\Services\TestService();
    }

    public static function studyInsights(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('studyInsights');
        }

        return new \App\Services\StudyInsightsService();
    }

    public static function oauth(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('oauth');
        }

        return new \App\Services\OAuthService();
    }

    public static function studyPlan(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('studyPlan');
        }

        return new \App\Services\StudyPlanService();
    }

    public static function questionSchedule(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('questionSchedule');
        }

        return new \App\Services\QuestionScheduleService();
    }

    public static function dailySession(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('dailySession');
        }

        return new \App\Services\DailySessionService();
    }

    public static function aiChat(bool $getShared = true)
    {
        if ($getShared) {
            return static::getSharedInstance('aiChat');
        }

        return new \App\Services\AiChatService();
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
