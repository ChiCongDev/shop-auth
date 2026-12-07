<?php

namespace Tests\Feature;

use App\Http\Controllers\DoiTacOrderHangController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Khách lẻ của NV bán hàng (Sell thêm cột khach_hangs.la_khach_le — SPEC-khach-le.md bên Sell).
 *
 * Ở cổng đối tác: khách lẻ hiện cho đúng NV sở hữu như khách được gán. "Tự chọn khách khi NV chỉ có
 * 1 khách" đếm MỌI khách của NV, cả khách lẻ (chốt 2026-12-03) — cùng luật với Sell, nơi trang Tạo đơn
 * hàng của cổng này lấy khách mặc định qua API nội bộ.
 *
 * AN TOÀN: giống SanPhamAnShopAuthTest — ép SQLite :memory: ngay sau khi nạp cấu hình, không bao giờ
 * chạm MySQL dùng chung với Sell.
 */
class KhachLeShopAuthTest extends TestCase
{
    public function createApplication()
    {
        $app = require dirname(__DIR__, 2) . '/bootstrap/app.php';

        $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) {
            $sqlite = $app['config']->get('database.connections.sqlite');
            $sqlite['url'] = null;
            $sqlite['database'] = ':memory:';
            $sqlite['foreign_key_constraints'] = false;
            $app['config']->set('database.default', 'sqlite');
            $app['config']->set('database.connections', ['sqlite' => $sqlite]);
        });

        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            $this->fail('Test này chỉ được chạy trên SQLite :memory:, không bao giờ trên MySQL thật.');
        }

        $this->taoBang();
    }

    public function test_khong_tu_chon_khach_khi_nv_co_khach_thuong_va_khach_le(): void
    {
        $this->khach('Khach chinh', false, 5);
        $this->khach('', true, 5);

        session(['doi_tac_quyen' => 'nhan_vien_ban_hang_cap_1', 'doi_tac_id' => 5]);
        $data = app(DoiTacOrderHangController::class)->apiKhachHangMacDinh()->getData(true);

        $this->assertFalse($data['auto_select']);
        $this->assertNull($data['data']);
    }

    public function test_tu_chon_khach_le_khi_do_la_khach_duy_nhat_cua_nv(): void
    {
        $khachLe = $this->khach('Lan', true, 5);
        $this->khach('Khach cua NV khac', false, 6);

        session(['doi_tac_quyen' => 'nhan_vien_ban_hang_cap_1', 'doi_tac_id' => 5]);
        $data = app(DoiTacOrderHangController::class)->apiKhachHangMacDinh()->getData(true);

        $this->assertTrue($data['auto_select']);
        $this->assertSame($khachLe, $data['data']['id']);
    }

    public function test_tim_khach_order_thay_khach_le_cua_minh_khong_thay_cua_nv_khac(): void
    {
        $cuaToi = $this->khach('Lan', true, 5);
        $this->khach('Lan Anh', true, 6);

        session(['doi_tac_quyen' => 'nhan_vien_ban_hang_cap_1', 'doi_tac_id' => 5]);
        $data = app(DoiTacOrderHangController::class)
            ->apiTimKiemKhachHang(Request::create('/', 'GET', ['tu_khoa' => 'Lan']))
            ->getData(true);

        $this->assertSame([$cuaToi], array_column($data['data'], 'id'));
    }

    // =====================================================================

    private function khach(string $ten, bool $laKhachLe, int $nhanVienId): int
    {
        $id = DB::table('khach_hangs')->insertGetId([
            'ten' => $ten,
            'ma_khach_hang' => ($laKhachLe ? 'KL' : 'KH') . random_int(100000, 999999),
            'nhan_vien_id' => $nhanVienId,
            'la_khach_le' => $laKhachLe,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('khach_hang_nhan_vien')->insert(['khach_hang_id' => $id, 'nhan_vien_id' => $nhanVienId, 'created_at' => now()]);

        return $id;
    }

    private function taoBang(): void
    {
        Schema::create('nhan_viens', function (Blueprint $t) {
            $t->id();
            $t->string('ten');
            $t->string('email')->nullable();
            $t->string('mat_khau')->nullable();
            $t->string('quyen');
            $t->boolean('da_khoa_dang_nhap')->default(false);
            $t->timestamps();
        });
        Schema::create('khach_hangs', function (Blueprint $t) {
            $t->id();
            $t->string('ten');
            $t->string('sdt')->nullable();
            $t->string('ma_khach_hang')->nullable();
            $t->string('email')->nullable();
            $t->unsignedBigInteger('nhom_khach_hang_id')->nullable();
            $t->unsignedBigInteger('nhan_vien_id');
            $t->boolean('la_khach_le')->default(false);
            $t->string('link_facebook', 500)->nullable();
            $t->string('sdt_zalo', 20)->nullable();
            $t->timestamps();
        });
        Schema::create('khach_hang_nhan_vien', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('khach_hang_id');
            $t->unsignedBigInteger('nhan_vien_id');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('nhom_khach_hangs', function (Blueprint $t) {
            $t->id();
            $t->string('ten');
            $t->unsignedBigInteger('chinh_sach_gia_id')->nullable();
            $t->timestamps();
        });
        Schema::create('chinh_sach_gias', function (Blueprint $t) {
            $t->id();
            $t->string('loai_gia');
            $t->string('code')->nullable();
            $t->timestamps();
        });

        foreach ([5 => 'nhan_vien_ban_hang_cap_1', 6 => 'nhan_vien_ban_hang_cap_2'] as $id => $quyen) {
            DB::table('nhan_viens')->insert(['id' => $id, 'ten' => 'NV ' . $id, 'quyen' => $quyen, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
