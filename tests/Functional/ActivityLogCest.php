<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\ActivityLog;
use app\models\ActivityLogSearch;
use app\models\ApplicationSettings;
use app\models\User;
use app\tests\Support\FunctionalTester;
use Yii;
use yii\caching\ArrayCache;
use yii\rbac\DbManager;

final class ActivityLogCest
{
    public function _before(FunctionalTester $I): void
    {
        Yii::$app->set('authManager', DbManager::class);
        Yii::$app->set('cache', ArrayCache::class);
    }

    public function recordsSuccessfulAuthenticationAndSignedInVisits(FunctionalTester $I): void
    {
        $user = $this->user($I, 'customer');
        $existing = (int) ActivityLog::find()->count();
        $I->amOnRoute('site/login');
        $I->assertSame($existing, (int) ActivityLog::find()->count());
        $I->submitForm('#login-form', [
            'LoginForm[username]' => $user->username,
            'LoginForm[password]' => 'IncorrectPassword!',
        ]);
        $I->assertSame(0, (int) ActivityLog::find()->where(['user_id' => $user->getPrimaryKey()])->count());
        $I->submitForm('#login-form', [
            'LoginForm[username]' => $user->username,
            'LoginForm[password]' => 'ActivityTest123!',
        ]);
        $I->assertSame(1, (int) ActivityLog::find()->where([
            'user_id' => $user->getPrimaryKey(),
            'event' => ActivityLog::LOGIN,
        ])->count());
        $loginLog = ActivityLog::findOne([
            'user_id' => $user->getPrimaryKey(),
            'event' => ActivityLog::LOGIN,
        ]);
        $I->assertNotNull($loginLog);
        $I->assertSame('site/login', $loginLog->route);
        $I->assertSame('web', $loginLog->source ?? 'web');
        $I->assertSame($user->username, $loginLog->username_snapshot);
        $I->assertSame('POST', $loginLog->method);
        $I->assertSame(302, (int) $loginLog->status_code);

        $I->amOnRoute('site/profile', ['secret' => 'not-stored']);
        $I->seeResponseCodeIs(200);
        $I->assertSame(1, (int) ActivityLog::find()->where([
            'user_id' => $user->getPrimaryKey(),
            'event' => ActivityLog::PROFILE_VIEWED,
            'route' => 'site/profile',
        ])->count());
        $I->assertSame(0, (int) ActivityLog::find()->where(['like', 'route', 'not-stored'])->count());
        $before = (int) ActivityLog::find()->where(['user_id' => $user->getPrimaryKey(), 'event' => ActivityLog::VISIT])->count();
        $I->sendAjaxGetRequest('/index.php?r=notification%2Funread-count');
        $I->assertSame($before, (int) ActivityLog::find()->where([
            'user_id' => $user->getPrimaryKey(),
            'event' => ActivityLog::VISIT,
        ])->count());
        $I->sendAjaxPostRequest('/index.php?r=site%2Flogout');
        $I->assertSame(1, (int) ActivityLog::find()->where([
            'user_id' => $user->getPrimaryKey(),
            'event' => ActivityLog::LOGOUT,
        ])->count());
        $logoutLog = ActivityLog::findOne([
            'user_id' => $user->getPrimaryKey(),
            'event' => ActivityLog::LOGOUT,
        ]);
        $I->assertNotNull($logoutLog);
        $I->assertSame('site/logout', $logoutLog->route);
        $I->assertSame('POST', $logoutLog->method);
        $I->assertSame(302, (int) $logoutLog->status_code);
    }

    public function requestIpIsRecordedAndShownInActivityLog(FunctionalTester $I): void
    {
        $customer = $this->user($I, 'customer');
        $I->haveServerParameter('REMOTE_ADDR', '192.0.2.44');
        $I->haveHttpHeader('X-Forwarded-For', '198.51.100.77');
        $I->amLoggedInAs($customer);
        $I->amOnRoute('site/profile');
        $log = ActivityLog::findOne([
            'user_id' => $customer->id,
            'event' => ActivityLog::PROFILE_VIEWED,
            'route' => 'site/profile',
        ]);
        $I->assertNotNull($log);
        $I->assertSame('192.0.2.44', $log->ip_address);
        $I->assertNotSame('198.51.100.77', $log->ip_address);

        $I->amLoggedInAs($this->user($I, 'admin'));
        $I->amOnRoute('activity-log/index', ['ActivityLogSearch' => ['id' => $log->id]]);
        $I->see('IP', 'thead');
        $I->see($log->ip_address, 'tbody');
        $I->amOnRoute('activity-log/view', ['id' => $log->id]);
        $I->see('IP');
        $I->see($log->ip_address);
    }

    public function activityPageIsAdminOnlyAndSidebarGroupsStartOpen(FunctionalTester $I): void
    {
        $admin = $this->user($I, 'admin');
        $staff = $this->user($I, 'staff');
        $I->amLoggedInAs($staff);
        $I->amOnRoute('admin/activity');
        $I->seeResponseCodeIs(403);
        $I->amOnRoute('staff/index');
        $I->dontSee('Activity logs');
        $I->amLoggedInAs($admin);
        $I->amOnRoute('admin/activity');
        $I->seeResponseCodeIs(200);
        $I->see('Activity logs', 'h1');
        $I->see($admin->username);
        $I->seeElement('.sidebar-menu > .nav-item.menu-open');
        $I->see('Categories');
        $I->see('Roles');
        $I->amOnRoute('admin/activity', ['event' => 'logout']);
        $I->seeElement('select[name="event"] option[value="logout"][selected]');
        $I->submitForm('form[role="search"]', ['event' => 'logout']);
        $I->dontSee('Login', 'td:nth-child(4)');
    }

    public function deletingAUserKeepsTheirRecordedUsername(FunctionalTester $I): void
    {
        $user = $this->user($I, 'customer');
        $I->amLoggedInAs($user);
        $log = ActivityLog::findOne(['user_id' => $user->getPrimaryKey(), 'event' => ActivityLog::LOGIN]);
        $I->assertNotNull($log);
        $originalName = $user->username;
        $user->username = 'renamed_' . bin2hex(random_bytes(4));
        $I->assertTrue($user->save(false, ['username']));
        $I->assertSame($originalName, $log->actorLabel());
        Yii::$app->user->logout();
        $I->assertSame(1, $user->delete());
        $log->refresh();
        $I->assertNull($log->user_id);
        $I->assertSame($originalName, $log->actorLabel());
        $provider = (new ActivityLogSearch())->search(['ActivityLogSearch' => ['username' => $originalName]]);
        $I->assertContains((int) $log->id, array_map(static fn(ActivityLog $row): int => (int) $row->id, $provider->getModels()));
    }

    public function historicalMissingDataIsNotMisidentified(FunctionalTester $I): void
    {
        $admin = $this->user($I, 'admin');
        $log = new ActivityLog([
            'event' => ActivityLog::ACTION_FAILED,
            'created_at' => time(),
            'route' => 'historical-missing',
        ]);
        $I->assertTrue($log->save(false));
        $I->amLoggedInAs($admin);
        $I->amOnRoute('activity-log/index', ['ActivityLogSearch' => ['id' => $log->id]]);
        $I->see('Unknown', 'tbody');
        $I->see('Not recorded', 'tbody');
        $I->dontSee('Deleted user', 'tbody');
        $I->amOnRoute('activity-log/view', ['id' => $log->id]);
        $I->see('Unknown');
        $I->see('Not recorded');
    }

    public function mobileLoginAndLogoutRecordTheTokenOwner(FunctionalTester $I): void
    {
        $customer = $this->user($I, 'customer');
        $admin = $this->user($I, 'admin');
        $I->amLoggedInAs($admin);
        $I->haveHttpHeader('X-Cafebara-Client', 'mobile');
        $I->sendAjaxPostRequest('/index.php?r=api/auth/login', [
            'username' => $customer->username,
            'password' => 'ActivityTest123!',
        ]);
        $I->seeResponseCodeIs(200);
        $response = json_decode($I->grabPageSource(), true, 512, JSON_THROW_ON_ERROR);
        $log = ActivityLog::find()->where(['event' => ActivityLog::LOGIN, 'route' => 'api/auth/login'])->orderBy(['id' => SORT_DESC])->one();
        $I->assertNotNull($log);
        $I->assertEquals($customer->id, $log->user_id);
        $I->assertSame($customer->username, $log->username_snapshot);
        $I->assertSame('mobile', $log->source);
        $I->assertSame('POST', $log->method);
        $I->assertSame(200, (int) $log->status_code);

        $I->haveHttpHeader('Authorization', 'Bearer ' . $response['data']['token']);
        $I->sendAjaxPostRequest('/index.php?r=api/auth/logout');
        $I->seeResponseCodeIs(200);
        $log = ActivityLog::find()->where(['event' => ActivityLog::LOGOUT, 'route' => 'api/auth/logout'])->orderBy(['id' => SORT_DESC])->one();
        $I->assertNotNull($log);
        $I->assertEquals($customer->id, $log->user_id);
        $I->assertSame($customer->username, $log->username_snapshot);
        $I->assertSame('mobile', $log->source);
        $I->assertSame('POST', $log->method);
        $I->assertSame(200, (int) $log->status_code);

        // The functional app is shared across requests; drop the identity left by the previous one.
        Yii::$app->user->setIdentity(null);
        $I->haveHttpHeader('Authorization', 'Bearer invalid');
        $I->sendAjaxPostRequest('/index.php?r=api/auth/logout');
        $I->seeResponseCodeIs(401);
        $failed = ActivityLog::find()->where(['event' => ActivityLog::ACTION_FAILED, 'route' => 'api/auth/logout'])->orderBy(['id' => SORT_DESC])->one();
        $I->assertNotNull($failed);
        $I->assertNull($failed->user_id);
        $I->assertNull($failed->username_snapshot);
        $I->assertSame(401, (int) $failed->status_code);
    }

    public function mobileScreenViewsAreLoggedFromAllowListedScreensOnly(FunctionalTester $I): void
    {
        $customer = $this->user($I, 'customer');
        $I->haveHttpHeader('X-Cafebara-Client', 'mobile');
        $I->sendAjaxPostRequest('/index.php?r=api/auth/login', [
            'username' => $customer->username,
            'password' => 'ActivityTest123!',
        ]);
        $response = json_decode($I->grabPageSource(), true, 512, JSON_THROW_ON_ERROR);
        $I->haveHttpHeader('Authorization', 'Bearer ' . $response['data']['token']);

        $I->sendAjaxPostRequest('/index.php?r=api/activity/create', ['screen' => 'product', 'id' => 7, 'password' => 'secret']);
        $I->seeResponseCodeIs(201);
        $log = ActivityLog::find()->where(['route' => 'mobile/product'])->one();
        $I->assertNotNull($log);
        $I->assertSame(ActivityLog::VISIT, $log->event);
        $I->assertEquals($customer->id, $log->user_id);
        $I->assertSame('mobile', $log->source);
        $I->assertSame('id=7', $log->summary);
        $I->assertSame(201, (int) $log->status_code);
        $I->assertSame(0, (int) ActivityLog::find()->where(['route' => 'api/activity/create'])->count());

        $I->sendAjaxPostRequest('/index.php?r=api/activity/create', ['screen' => '../admin']);
        $I->seeResponseCodeIs(422);
        $I->haveHttpHeader('Authorization', 'Bearer invalid');
        $I->sendAjaxPostRequest('/index.php?r=api/activity/create', ['screen' => 'cart']);
        $I->seeResponseCodeIs(401);
    }

    public function registrationKeepsBothRegistrationAndLoginEvents(FunctionalTester $I): void
    {
        $name = 'register_' . bin2hex(random_bytes(4));
        $I->sendAjaxPostRequest('/index.php?r=site/register', ['RegisterForm' => [
            'username' => $name,
            'email' => $name . '@example.test',
            'fullName' => 'Activity test user',
            'password' => 'ActivityTest123!',
            'passwordConfirm' => 'ActivityTest123!',
        ]]);
        $I->seeResponseCodeIs(302);
        $user = User::findOne(['username' => $name]);
        $I->assertNotNull($user);
        foreach ([ActivityLog::REGISTER, ActivityLog::LOGIN] as $event) {
            $log = ActivityLog::findOne(['user_id' => $user->id, 'event' => $event]);
            $I->assertNotNull($log);
            $I->assertSame($name, $log->username_snapshot);
            $I->assertSame('POST', $log->method);
            $I->assertSame(302, (int) $log->status_code);
        }
    }

    public function mobileRegistrationRecordsTheNewAccount(FunctionalTester $I): void
    {
        $name = 'mobile_' . bin2hex(random_bytes(4));
        $I->haveHttpHeader('X-Cafebara-Client', 'mobile');
        $I->sendAjaxPostRequest('/index.php?r=api/auth/register', [
            'username' => $name,
            'email' => $name . '@example.test',
            'fullName' => 'Activity test user',
            'password' => 'ActivityTest123!',
            'passwordConfirm' => 'ActivityTest123!',
        ]);
        $I->seeResponseCodeIs(200);
        $user = User::findOne(['username' => $name]);
        $I->assertNotNull($user);
        $log = ActivityLog::findOne(['user_id' => $user->id, 'event' => ActivityLog::REGISTER]);
        $I->assertNotNull($log);
        $I->assertSame($name, $log->username_snapshot);
        $I->assertSame('mobile', $log->source);
        $I->assertSame('POST', $log->method);
        $I->assertSame(200, (int) $log->status_code);
    }

    public function expiredLogsAreDeletedDuringRequests(FunctionalTester $I): void
    {
        $settings = ApplicationSettings::current();
        $settings->logs_expiration_days = 90;
        $I->assertTrue($settings->save());
        $suffix = bin2hex(random_bytes(4));
        $expired = [];
        foreach ([ActivityLog::VISIT, ActivityLog::LOGIN, ActivityLog::LOGOUT] as $event) {
            $log = new ActivityLog([
                'event' => $event,
                'route' => 'expired-' . $suffix,
                'created_at' => time() - 90 * 86400 - 10,
            ]);
            $I->assertTrue($log->save(false));
            $expired[] = $log->id;
        }
        $retained = new ActivityLog([
            'event' => ActivityLog::VISIT,
            'route' => 'retained-' . $suffix,
            'created_at' => time() - 90 * 86400 + 30,
        ]);
        $I->assertTrue($retained->save(false));
        $I->amOnRoute('site/index');
        foreach ($expired as $id) {
            $I->assertNull(ActivityLog::findOne($id));
        }
        $I->assertNotNull(ActivityLog::findOne($retained->id));

        $later = new ActivityLog([
            'event' => ActivityLog::VISIT,
            'route' => 'later-' . $suffix,
            'created_at' => time() - 91 * 86400,
        ]);
        $I->assertTrue($later->save(false));
        $I->amOnRoute('site/index');
        $I->assertNotNull(ActivityLog::findOne($later->id));
        $settings->logs_expiration_days = 30;
        $I->assertTrue($settings->save());
        $I->amOnRoute('site/index');
        $I->assertNull(ActivityLog::findOne($later->id));
        $I->assertNull(ActivityLog::findOne($retained->id));
    }

    public function retentionMigrationCanBeRetriedWithoutLosingSettings(FunctionalTester $I): void
    {
        require_once Yii::getAlias('@app/migrations/m261120_170000_add_activity_log_retention.php');
        $settings = ApplicationSettings::current();
        $settings->logs_expiration_days = 37;
        $I->assertTrue($settings->save());
        $migration = new \m261120_170000_add_activity_log_retention();
        $migration->safeUp();
        $migration->safeUp();
        $I->assertEquals(37, ApplicationSettings::current()->logs_expiration_days);
    }

    public function usernameMigrationCanBeRetriedWithoutChangingExistingLogs(FunctionalTester $I): void
    {
        require_once Yii::getAlias('@app/migrations/m261203_010000_add_activity_log_username_snapshot.php');
        $log = new ActivityLog([
            'event' => ActivityLog::VISIT,
            'route' => 'snapshot-migration-test',
            'created_at' => time(),
            'username_snapshot' => 'stored_name',
        ]);
        $I->assertTrue($log->save(false));
        $migration = new \m261203_010000_add_activity_log_username_snapshot();
        $migration->safeUp();
        $migration->safeUp();
        $log->refresh();
        $I->assertSame('stored_name', $log->username_snapshot);
    }

    public function searchPaginationAndGranularPermissions(FunctionalTester $I): void
    {
        $admin = $this->user($I, 'admin');
        $staff = $this->user($I, 'staff');
        $suffix = bin2hex(random_bytes(4));
        $route = 'fixture-' . $suffix;
        $date = new \DateTimeImmutable('today', new \DateTimeZone(Yii::$app->formatter->timeZone ?: Yii::$app->timeZone));
        $timestamp = $date->setTime(12, 0)->getTimestamp();
        $logs = [];
        for ($i = 0; $i < 12; $i++) {
            $log = new ActivityLog([
                'user_id' => $staff->id,
                'event' => ActivityLog::VISIT,
                'route' => $route,
                'created_at' => $timestamp,
            ]);
            $I->assertTrue($log->save(false));
            $logs[] = $log;
        }

        $I->amLoggedInAs($admin);
        $I->amOnRoute('activity-log/index', [
            'ActivityLogSearch' => ['username' => $staff->username, 'route' => $route, 'user_id' => $staff->id],
            'event' => 'visit',
            'created_from' => $date->format('Y-m-d'),
            'created_to' => $date->format('Y-m-d'),
            'per-page' => 100,
        ]);
        $I->seeResponseCodeIs(200);
        $pageSize = (int) ApplicationSettings::pagination()['pageSize'];
        $I->seeNumberOfElements('tbody tr[data-key]', $pageSize);
        $I->see("1-{$pageSize} of 12");
        $I->amOnRoute('activity-log/index', ['ActivityLogSearch' => ['id' => $logs[0]->id]]);
        $I->seeNumberOfElements('tbody tr[data-key]', 1);
        $I->amOnRoute('activity-log/view', ['id' => $logs[0]->id]);
        $I->seeResponseCodeIs(200);
        $I->see($staff->username);
        $I->see($route);
        $I->amOnRoute('admin-role/index');
        foreach (['activityLog.index', 'activityLog.view', 'notification.index', 'notification.read'] as $permission) {
            $I->seeElement('input[data-role="admin"][data-permission="' . $permission . '"]');
        }

        $I->amOnRoute('activity-log/index', ['ActivityLogSearch' => ['username' => ['invalid']]]);
        $I->seeResponseCodeIs(200);
        $I->see('Username must be a string');
        $I->dontSee($route);
        $I->amOnRoute('activity-log/index', ['created_from' => ['invalid']]);
        $I->seeResponseCodeIs(200);
        $I->dontSee($route);
        $search = new ActivityLogSearch();
        $provider = $search->search(['created_from' => '2024-02-01', 'created_to' => '2024-01-01']);
        $I->assertSame(0, $provider->getTotalCount());
        $I->assertTrue($search->filters->hasErrors('created_to'));

        $extra = new ActivityLog([
            'user_id' => $admin->id,
            'event' => ActivityLog::VISIT,
            'route' => $route,
            'created_at' => $timestamp,
        ]);
        $I->assertTrue($extra->save(false));
        foreach (['username' => $admin->id, '-username' => $staff->id] as $sort => $expectedUser) {
            $provider = (new ActivityLogSearch())->search(['ActivityLogSearch' => ['route' => $route]]);
            $provider->getSort()->params = ['sort' => $sort];
            $I->assertEquals($expectedUser, $provider->getModels()[0]->user_id);
        }

        $auth = Yii::$app->authManager;
        $role = $auth->createRole('activity_index_' . $suffix);
        $auth->add($role);
        $auth->addChild($role, $auth->getPermission('activityLog.index'));
        $auth->assign($role, $staff->id);
        $I->amLoggedInAs($staff);
        $I->amOnRoute('activity-log/index');
        $I->seeResponseCodeIs(200);
        $I->see('Activity logs');
        $I->dontSeeElement('tbody a.btn');
        $I->amOnRoute('activity-log/view', ['id' => $logs[0]->id]);
        $I->seeResponseCodeIs(403);
        $auth->addChild($role, $auth->getPermission('activityLog.view'));
        $I->amLoggedInAs($staff);
        $I->amOnRoute('activity-log/view', ['id' => $logs[0]->id]);
        $I->seeResponseCodeIs(200);
    }

    public function permissionMigrationGrantsExistingAndInheritedRoles(FunctionalTester $I): void
    {
        require_once Yii::getAlias('@app/migrations/m261120_150000_add_activity_notification_permissions.php');
        $auth = Yii::$app->authManager;
        $suffix = bin2hex(random_bytes(4));
        foreach (['admin', 'staff'] as $name) {
            $role = $auth->createRole('migration_' . $name . '_' . $suffix);
            $auth->add($role);
            $auth->addChild($role, $auth->getRole($name));
        }
        $migration = new \m261120_150000_add_activity_notification_permissions();
        $migration->safeUp();
        $migration->safeUp();

        foreach ($auth->getRoles() as $role) {
            $permissions = $auth->getPermissionsByRole($role->name);
            $I->assertArrayHasKey('notification.index', $permissions);
            $I->assertArrayHasKey('notification.read', $permissions);
        }
        foreach (['admin' => true, 'staff' => false] as $name => $expected) {
            $permissions = $auth->getPermissionsByRole('migration_' . $name . '_' . $suffix);
            $I->assertSame($expected, isset($permissions['activityLog.index']));
            $I->assertSame($expected, isset($permissions['activityLog.view']));
        }
    }

    private function user(FunctionalTester $I, string $role): User
    {
        $name = $role . '_' . bin2hex(random_bytes(4));
        $user = new User([
            'username' => $name,
            'email' => $name . '@example.test',
            'full_name' => 'Activity test user',
            'status' => User::STATUS_ACTIVE,
        ]);
        $user->setPassword('ActivityTest123!');
        $user->generateAuthKey();
        $I->assertTrue($user->save(), json_encode($user->getErrors()));
        Yii::$app->authManager->assign(Yii::$app->authManager->getRole($role), $user->id);

        return $user;
    }
}
