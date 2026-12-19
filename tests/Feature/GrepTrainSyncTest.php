<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\GrepTrainProgress;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class GrepTrainSyncTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/grep-train/progress';

    private function subscriber(): array
    {
        $user = User::factory()->create(['role' => UserRole::Learner]);
        Subscription::create(['user_id' => $user->id, 'status' => Subscription::ACTIVE, 'current_period_end' => now()->addMonth()]);
        $token = explode('|', $user->newSyncCode())[1];

        return [$user, ['Authorization' => "Bearer {$token}"]];
    }

    private function export(string $at, int $points = 10): array
    {
        return ['app' => 'grep-master', 'format' => 1, 'exportedAt' => $at,
            'learner' => ['skills' => [], 'course' => ['solved' => (object) ['0' => 100]], 'practice' => ['points' => $points, 'solved' => 1]]];
    }

    public function test_sync_code_carries_the_api_address_and_only_the_hash_is_stored(): void
    {
        $user = User::factory()->create();
        [$url, $token] = explode('|', $user->newSyncCode());

        $this->assertSame(url(self::URL), $url);
        $this->assertSame(hash('sha256', $token), $user->fresh()->sync_token_hash);
        $this->assertArrayNotHasKey('sync_token_hash', $user->fresh()->toArray());
    }

    public function test_first_upload_imports_then_reads_back_on_another_device(): void
    {
        [, $auth] = $this->subscriber();

        $this->getJson(self::URL, $auth)->assertNoContent();
        $this->putJson(self::URL, $this->export('2026-12-19T10:00:00.000Z'), $auth)->assertNoContent();

        $this->getJson(self::URL, $auth)->assertOk()
            ->assertJsonPath('exportedAt', '2026-12-19T10:00:00.000Z')
            ->assertJsonPath('learner.practice.points', 10);
        // Challenge 0 solved is an object key; it must not come back as a list.
        $this->assertStringContainsString('"solved":{"0":100}', $this->getJson(self::URL, $auth)->getContent());
    }

    public function test_newer_save_wins_and_older_one_gets_409_with_the_newer(): void
    {
        [$user, $auth] = $this->subscriber();
        $this->putJson(self::URL, $this->export('2026-12-19T12:00:00.000Z', 50), $auth)->assertNoContent();

        $this->putJson(self::URL, $this->export('2026-12-19T11:00:00.000Z', 5), $auth)
            ->assertStatus(409)->assertJsonPath('learner.practice.points', 50);
        $this->putJson(self::URL, $this->export('2026-12-19T13:00:00.000Z', 60), $auth)->assertNoContent();

        $this->assertSame(60, json_decode(GrepTrainProgress::where('user_id', $user->id)->first()->data, true)['learner']['practice']['points']);
    }

    public function test_bad_tokens_lapsed_plans_and_bad_bodies_are_refused(): void
    {
        [$user, $auth] = $this->subscriber();

        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL, ['Authorization' => 'Bearer nope'])->assertUnauthorized();
        $this->putJson(self::URL, ['app' => 'something-else', 'format' => 1, 'exportedAt' => 'x', 'learner' => 3], $auth)
            ->assertUnprocessable();

        $user->subscription->update(['current_period_end' => now()->subDay()]);
        $this->getJson(self::URL, $auth)->assertStatus(402);
    }

    public function test_a_new_code_disconnects_the_old_one(): void
    {
        [$user, $auth] = $this->subscriber();
        $user->newSyncCode();

        $this->getJson(self::URL, $auth)->assertUnauthorized();
    }

    public function test_api_allows_the_game_origin(): void
    {
        [, $auth] = $this->subscriber();

        $this->getJson(self::URL, $auth + ['Origin' => 'https://davidtbilisi.github.io'])
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function test_profile_card_offers_subscribe_or_a_sync_code(): void
    {
        $learner = User::factory()->create(['role' => UserRole::Learner]);
        $this->actingAs($learner)->get('/profile')->assertOk()->assertSee('Subscribe with TBC');

        [$subscriber] = $this->subscriber();
        $this->actingAs($subscriber);
        Volt::test('profile.plan-and-sync-form')
            ->assertSee('Active. Renews on')
            ->call('makeCode')
            ->assertSee(url(self::URL).'|');
    }
}
