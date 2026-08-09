<?php
namespace Tests\Unit;
use App\Services\TelegramService;use Illuminate\Http\Client\Request;use Illuminate\Support\Facades\Http;use Tests\TestCase;
class TelegramServiceLocalPhotoTest extends TestCase {public function test_local_photo_is_uploaded_as_multipart_instead_of_sent_as_a_windows_url():void{$path=tempnam(sys_get_temp_dir(),'photo').'.png';file_put_contents($path,'fake-image');Http::fake(['api.telegram.org/*'=>Http::response(['ok'=>true,'result'=>['photo'=>[['file_id'=>'local-photo-id']]]])]);$result=app(TelegramService::class)->sendPhoto(123,$path);$this->assertTrue($result['ok']);Http::assertSent(fn(Request $request)=>$request->isMultipart()&&str_contains($request->url(),'/sendPhoto'));@unlink($path);}}
