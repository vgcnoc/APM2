<?php

namespace Tests\Unit;

use App\Services\DataMigrationService;
use App\Support\NetworkCredentials;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class NetworkCredentialWhitespaceTest extends TestCase
{
    protected function tearDown(): void
    {
        TrimStrings::flushState();
        parent::tearDown();
    }

    public function test_request_keeps_password_spaces_but_trims_username_edges(): void
    {
        (new Middleware)->trimStrings(except: NetworkCredentials::PASSWORD_FIELDS);
        foreach (['POST', 'PUT', 'PATCH'] as $method) {
            $payload = ['pppoe_user' => '  dede  mulyadi  ', 'hotspot_user' => '  member name  ', 'name' => '  Customer  '];
            foreach (NetworkCredentials::PASSWORD_FIELDS as $field) $payload[$field] = '  secret with  spaces  ';
            $request = Request::create('/onts', $method, $payload);
            (new TrimStrings)->handle($request, fn ($request) => (new ConvertEmptyStringsToNull)->handle($request, fn () => null));
            $this->assertSame('dede  mulyadi', $request->input('pppoe_user'));
            $this->assertSame('member name', $request->input('hotspot_user'));
            $this->assertSame('Customer', $request->input('name'));
            foreach (NetworkCredentials::PASSWORD_FIELDS as $field) $this->assertSame('  secret with  spaces  ', $request->input($field), $field);
        }
        $this->assertStringContainsString('trimStrings(except: \\App\\Support\\NetworkCredentials::PASSWORD_FIELDS)', file_get_contents(dirname(__DIR__, 2).'/bootstrap/app.php'));
    }

    public function test_csv_import_keeps_password_bytes_and_username_internal_spaces(): void
    {
        $service = new DataMigrationService;
        foreach (NetworkCredentials::PASSWORD_FIELDS as $field) {
            $row = $service->parseCsv('username_pppoe,'.$field.",name\n\"  dede  mulyadi  \",\"  exact  password  \",\"  Customer  \"\n")[0];
            $this->assertSame('dede  mulyadi', $row['username_pppoe']);
            $this->assertSame('  exact  password  ', $row[$field]);
            $this->assertSame('Customer', $row['name']);
        }
    }

    public function test_csv_handles_zero_and_all_space_passwords_without_trimming_them_to_empty(): void
    {
        $rows = (new DataMigrationService)->parseCsv("username_pppoe,password_pppoe\n\" name \r\n\",\"0\"\nuser,\"   \"\n");
        $this->assertSame('0', $rows[0]['password_pppoe']);
        $this->assertSame('   ', $rows[1]['password_pppoe']);
    }

    public function test_padded_and_extra_csv_columns_do_not_change_password_bytes(): void
    {
        $rows = (new DataMigrationService)->parseCsv("username_pppoe,password_pppoe,name\nuser,\"  pass  \"\nuser2,\" second \", Name ,extra\n");
        $this->assertSame(['username_pppoe' => 'user', 'password_pppoe' => '  pass  ', 'name' => ''], $rows[0]);
        $this->assertSame(' second ', $rows[1]['password_pppoe']);
        $this->assertSame('Name', $rows[1]['name']);
    }
}
