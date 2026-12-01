<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserDirectorySpreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

final class UserDirectoryExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_exports_everyone_or_the_ordered_filtered_results_as_excel(): void
    {
        $endpoint = '/api/v1/workspace/users/export';
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'export-admin@example.test']);
        $first = User::factory()->create(['email' => 'first@example.test', 'name' => '=1+1 & Test']);
        $second = User::factory()->create(['email' => 'second@example.test']);
        $this->actingAs($first)->postJson($endpoint, ['scope' => 'all'])->assertForbidden();

        $all = $this->sheet($this->actingAs($admin)->postJson($endpoint, ['scope' => 'all']), 'all');
        $this->assertStringContainsString($admin->email, $all);
        $this->assertStringContainsString($first->email, $all);
        $this->assertStringContainsString($second->email, $all);

        $selection = ['scope' => 'filtered', 'user_ids' => [$second->id, $first->id]];
        $filtered = $this->sheet($this->postJson($endpoint, $selection), 'filtered');
        $this->assertStringNotContainsString($admin->email, $filtered);
        $this->assertStringContainsString('=1+1 &amp; Test', $filtered);
        $this->assertStringNotContainsString('<f>', $filtered);
        $this->assertStringNotContainsString((string) $first->password, $filtered);
        $this->assertLessThan(strpos($filtered, $first->email), strpos($filtered, $second->email));
        $this->postJson($endpoint, ['scope' => 'filtered'])->assertUnprocessable();
        $this->postJson($endpoint, ['scope' => 'filtered', 'user_ids' => [9999999]])->assertConflict();
    }

    private function sheet(TestResponse $response, string $scope): string
    {
        $response->assertOk()->assertDownload('yerh-users-'.$scope.'.xlsx')
            ->assertHeader('Content-Type', UserDirectorySpreadsheet::CONTENT_TYPE);
        $name = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($name));
        try {
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertIsString($sheet);

            return $sheet;
        } finally {
            $zip->close();
            unlink($name);
        }
    }
}
