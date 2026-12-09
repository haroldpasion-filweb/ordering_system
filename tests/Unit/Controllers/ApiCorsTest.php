<?php

declare(strict_types=1);

namespace app\tests\Unit\Controllers;

use app\modules\api\controllers\ProductController;
use app\modules\api\Module as ApiModule;
use Codeception\Test\Unit;
use yii\filters\Cors;
use yii\web\Request;

final class ApiCorsTest extends Unit
{
    public function testEveryVerbRestrictedRouteHasAVerbLessRuleSoPreflightIsNotA404(): void
    {
        $rules = ApiModule::urlRules();

        foreach (array_keys($rules) as $pattern) {
            if (preg_match('/^(GET|POST|PATCH|DELETE) (.+)$/', $pattern, $m)) {
                self::assertArrayHasKey($m[2], $rules, "Missing verb-less rule for {$pattern}");
            }
        }
    }

    public function testPreflightAllowsMobileClientHeaderWithoutAllowingArbitraryHeaders(): void
    {
        $controller = (new \ReflectionClass(ProductController::class))->newInstanceWithoutConstructor();
        $config = $controller->behaviors()['cors']['cors'];
        $config['Origin'] = ['http://localhost'];
        $request = $this->getMockBuilder(Request::class)->onlyMethods(['getIsOptions'])->getMock();
        $request->method('getIsOptions')->willReturn(true);
        $cors = new Cors(['cors' => $config, 'request' => $request]);

        $headers = $cors->prepareHeaders([
            'Origin' => 'http://localhost',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization,content-type,x-cafebara-client,x-cafebara-app,x-unlisted',
        ]);

        self::assertSame('http://localhost', $headers['Access-Control-Allow-Origin']);
        self::assertSame(
            'authorization, content-type, x-cafebara-client, x-cafebara-app',
            strtolower($headers['Access-Control-Allow-Headers']),
        );
    }
}
