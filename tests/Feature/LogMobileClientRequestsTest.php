<?php

namespace Tests\Feature;

use App\Http\Middleware\LogMobileClientRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

class LogMobileClientRequestsTest extends TestCase
{
    private TestHandler $staffHandler;

    private TestHandler $studentHandler;

    private TestHandler $mobileHandler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staffHandler = new TestHandler;
        $this->studentHandler = new TestHandler;
        $this->mobileHandler = new TestHandler;

        Log::forgetChannel('myinu_staff');
        Log::forgetChannel('myinu_student');
        Log::forgetChannel('myinu_mobile');

        config([
            'logging.channels.myinu_staff' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'level' => 'debug',
            ],
            'logging.channels.myinu_student' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'level' => 'debug',
            ],
            'logging.channels.myinu_mobile' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'level' => 'debug',
            ],
        ]);

        Log::channel('myinu_staff')->getLogger()->setHandlers([$this->staffHandler]);
        Log::channel('myinu_student')->getLogger()->setHandlers([$this->studentHandler]);
        Log::channel('myinu_mobile')->getLogger()->setHandlers([$this->mobileHandler]);
    }

    public function test_staff_mobile_route_logs_to_myinu_staff_channel_and_sets_request_id(): void
    {
        Route::post('/api/v1/mobile/staff/_test-log-ok', function () {
            return response()->json([
                'status' => 'success',
                'message' => 'OK',
                'data' => ['ok' => true],
            ], 200);
        });

        $response = $this->postJson('/api/v1/mobile/staff/_test-log-ok', [
            'username' => 'dosen01',
            'password' => 'rahasia-banget',
            'fcm_token' => 'secret-fcm-token',
            'face_embedding' => [0.1, 0.2, 0.3],
            'catatan' => 'uji log staff',
        ]);

        $response->assertStatus(200);
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));

        $records = $this->staffHandler->getRecords();
        $this->assertCount(1, $records);
        $this->assertCount(0, $this->studentHandler->getRecords());

        $record = $records[0];
        $this->assertSame('INFO', $record->level->getName());
        $this->assertSame('myinu-staff', $record->context['client']);
        $this->assertSame('route', $record->context['detected_by']);
        $this->assertSame(200, $record->context['status']);
        $this->assertSame('dosen01', $record->context['payload']['username']);
        $this->assertSame('[REDACTED]', $record->context['payload']['password']);
        $this->assertSame('[REDACTED]', $record->context['payload']['fcm_token']);
        $this->assertSame('[REDACTED]', $record->context['payload']['face_embedding']);
        $this->assertSame('uji log staff', $record->context['payload']['catatan']);
    }

    public function test_student_mobile_route_logs_404_as_warning_to_myinu_student_channel(): void
    {
        $response = $this->getJson('/api/v1/mobile/mahasiswa/_endpoint-tidak-ada');

        $response->assertStatus(404);
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));

        $records = $this->studentHandler->getRecords();
        $this->assertCount(1, $records);
        $this->assertCount(0, $this->staffHandler->getRecords());

        $record = $records[0];
        $this->assertSame('WARNING', $record->level->getName());
        $this->assertSame('myinu-student', $record->context['client']);
        $this->assertSame('route', $record->context['detected_by']);
        $this->assertSame(404, $record->context['status']);
    }

    public function test_header_and_device_name_route_shared_endpoints_correctly(): void
    {
        Route::post('/api/v1/_test-shared-endpoint', function (Request $request) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data yang diberikan tidak valid.',
                'errors' => ['password' => ['Password wajib diisi.']],
            ], 422);
        });

        $this->withHeaders([
            'X-Client-App' => 'myinu-student',
            'X-App-Version' => '1.0.17+18',
        ])->postJson('/api/v1/_test-shared-endpoint', ['identifier' => '240101'])
            ->assertStatus(422);

        $studentRecords = $this->studentHandler->getRecords();
        $this->assertCount(1, $studentRecords);
        $this->assertSame('header', $studentRecords[0]->context['detected_by']);
        $this->assertSame('1.0.17+18', $studentRecords[0]->context['app_version']);
        $this->assertSame('WARNING', $studentRecords[0]->level->getName());
        $this->assertArrayHasKey('validation_errors', $studentRecords[0]->context);
        $this->assertSame('[REDACTED]', $studentRecords[0]->context['validation_errors']['password']);

        $this->flushHeaders();
        $this->postJson('/api/v1/_test-shared-endpoint', [
            'login' => 'staff01',
            'device_name' => 'myinu-staff-mobile',
        ])->assertStatus(422);

        $staffRecords = $this->staffHandler->getRecords();
        $this->assertCount(1, $staffRecords);
        $this->assertSame('device_name', $staffRecords[0]->context['detected_by']);
    }

    public function test_passport_token_name_identifies_mobile_client_on_shared_endpoint(): void
    {
        $fakeUser = new class
        {
            public int $id = 99;

            public string $username = 'mahasiswa99';

            public function token(): object
            {
                return (object) ['name' => 'myinu-student-mobile'];
            }
        };

        $request = Request::create('/api/modules/my-modules', 'GET');
        $request->setUserResolver(fn () => $fakeUser);

        $middleware = new LogMobileClientRequests;
        $response = $middleware->handle($request, fn () => response()->json(['status' => 'success'], 200));

        $this->assertSame(200, $response->getStatusCode());
        $records = $this->studentHandler->getRecords();
        $this->assertCount(1, $records);
        $this->assertSame('token_name', $records[0]->context['detected_by']);
        $this->assertSame(99, $records[0]->context['user_id']);
        $this->assertSame('mahasiswa99', $records[0]->context['username']);
        $this->assertSame('myinu-student-mobile', $records[0]->context['token_name']);
    }

    public function test_dart_user_agent_fallback_logs_to_myinu_mobile_and_web_is_ignored(): void
    {
        Route::get('/api/_test-any', fn () => response()->json(['status' => 'success'], 200));

        // Request web biasa tidak dicatat ke kanal mobile
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0'])
            ->getJson('/api/_test-any')
            ->assertStatus(200);

        $this->assertCount(0, $this->staffHandler->getRecords());
        $this->assertCount(0, $this->studentHandler->getRecords());
        $this->assertCount(0, $this->mobileHandler->getRecords());

        // Request Dart tanpa identitas spesifik masuk ke kanal fallback myinu_mobile
        $this->withHeaders(['User-Agent' => 'Dart/3.6 (dart:io)'])
            ->getJson('/api/_test-any')
            ->assertStatus(200);

        $mobileRecords = $this->mobileHandler->getRecords();
        $this->assertCount(1, $mobileRecords);
        $this->assertSame('myinu-unknown', $mobileRecords[0]->context['client']);
        $this->assertSame('user_agent', $mobileRecords[0]->context['detected_by']);
    }

    public function test_server_exception_logs_error_level_with_exception_details(): void
    {
        Route::get('/api/v1/mobile/staff/_test-boom', function () {
            throw new \RuntimeException('Simulasi error server mobile');
        });

        $response = $this->getJson('/api/v1/mobile/staff/_test-boom');
        $response->assertStatus(500);

        $records = $this->staffHandler->getRecords();
        $this->assertCount(1, $records);
        $this->assertSame('ERROR', $records[0]->level->getName());
        $this->assertSame(\RuntimeException::class, $records[0]->context['exception']['class']);
        $this->assertSame('Simulasi error server mobile', $records[0]->context['exception']['message']);
        $this->assertArrayHasKey('trace', $records[0]->context['exception']);
    }
}
