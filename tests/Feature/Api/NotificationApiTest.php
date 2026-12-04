<?php

namespace Tests\Feature\Api;

use App\Models\AdminNotification;
use App\Models\Comment;
use App\Models\Media;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::disableForeignKeyConstraints();

        foreach ([
            'files',
            'reactions',
            'notifications',
            'comments',
            'specifications',
            'products',
            'medias',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->nullable();
            $table->string('username')->nullable();
            $table->text('password')->nullable();
            $table->date('birthdate')->nullable();
            $table->foreignId('child_of')->nullable();
            $table->string('child_lock_code')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('medias', function (Blueprint $table): void {
            $table->id();
            $table->json('media_title')->nullable();
            $table->longText('media_description')->nullable();
            $table->boolean('for_youth')->default(false);
            $table->foreignId('user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('product_name')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->decimal('reduction_rate', 3, 2)->nullable();
            $table->dateTime('price_reduction_end')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('comments', function (Blueprint $table): void {
            $table->id();
            $table->longText('comment_content')->nullable();
            $table->string('type')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('specifications', function (Blueprint $table): void {
            $table->id();
            $table->text('spec_content')->nullable();
            $table->foreignId('product_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->boolean('is_read')->default(false);
            $table->foreignId('from_user_id')->nullable();
            $table->foreignId('to_user_id')->nullable();
            $table->foreignId('media_id')->nullable();
            $table->foreignId('product_id')->nullable();
            $table->foreignId('comment_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('reactions', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->smallInteger('number_of_stars')->nullable();
            $table->foreignId('media_id')->nullable();
            $table->foreignId('product_id')->nullable();
            $table->foreignId('comment_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('files', function (Blueprint $table): void {
            $table->id();
            $table->string('file_name')->nullable();
            $table->text('file_url');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('duration')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('comment_id')->nullable();
            $table->foreignId('product_id')->nullable();
            $table->foreignId('message_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::enableForeignKeyConstraints();
    }

    public function test_user_notifications_returns_notifications_received_by_user(): void
    {
        [$sender, $recipient, $otherUser] = $this->users();
        $media = Media::create(['media_title' => ['fr' => 'Video'], 'user_id' => $sender->id]);
        $product = Product::create(['product_name' => 'Livre', 'user_id' => $sender->id]);
        $comment = Comment::create(['comment_content' => 'Bonjour', 'type' => 'post', 'user_id' => $sender->id]);
        $visible = AdminNotification::create([
            'type' => 'visible',
            'from_user_id' => $sender->id,
            'to_user_id' => $recipient->id,
            'media_id' => $media->id,
            'product_id' => $product->id,
            'comment_id' => $comment->id,
        ]);
        AdminNotification::create(['type' => 'hidden', 'from_user_id' => $sender->id, 'to_user_id' => $otherUser->id]);

        Sanctum::actingAs($recipient);

        $response = $this->getJson("/api/v1/notification/user/{$recipient->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id)
            ->assertJsonPath('data.0.from_user.id', $sender->id)
            ->assertJsonPath('data.0.to_user.id', $recipient->id)
            ->assertJsonPath('data.0.media.id', $media->id)
            ->assertJsonPath('data.0.product.id', $product->id)
            ->assertJsonPath('data.0.comment.id', $comment->id)
            ->assertJsonPath('count', 1);
    }

    public function test_unread_user_notifications_returns_only_unread_notifications_received_by_user(): void
    {
        [$sender, $recipient, $otherUser] = $this->users();
        $unread = AdminNotification::create([
            'type' => 'unread',
            'from_user_id' => $sender->id,
            'to_user_id' => $recipient->id,
            'is_read' => false,
        ]);
        AdminNotification::create([
            'type' => 'read',
            'from_user_id' => $sender->id,
            'to_user_id' => $recipient->id,
            'is_read' => true,
        ]);
        AdminNotification::create([
            'type' => 'other',
            'from_user_id' => $sender->id,
            'to_user_id' => $otherUser->id,
            'is_read' => false,
        ]);

        Sanctum::actingAs($recipient);

        $response = $this->getJson("/api/v1/notification/user/{$recipient->id}/unread");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $unread->id)
            ->assertJsonPath('data.0.is_read', false)
            ->assertJsonPath('count', 1);
    }

    public function test_legacy_user_notifications_endpoint_supports_expo_query_parameters(): void
    {
        [$sender, $recipient] = $this->users();
        $unread = AdminNotification::create([
            'type' => 'unread',
            'from_user_id' => $sender->id,
            'to_user_id' => $recipient->id,
            'is_read' => false,
        ]);
        AdminNotification::create([
            'type' => 'read',
            'from_user_id' => $sender->id,
            'to_user_id' => $recipient->id,
            'is_read' => true,
        ]);

        Sanctum::actingAs($recipient);

        $response = $this->getJson("/api/v1/notification/user-notifications?to_user_id={$recipient->id}&user_id={$recipient->id}&unread=1");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $unread->id);
    }

    public function test_user_cannot_access_another_users_notifications(): void
    {
        [$sender, $recipient, $otherUser] = $this->users();
        $notification = AdminNotification::create([
            'type' => 'private',
            'from_user_id' => $sender->id,
            'to_user_id' => $recipient->id,
        ]);

        Sanctum::actingAs($otherUser);

        $this->getJson("/api/v1/notification/user/{$recipient->id}")
            ->assertForbidden()
            ->assertJsonPath('success', false);

        $this->patchJson("/api/v1/notification/{$notification->id}/read")
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_notification_resource_route_rejects_non_numeric_identifiers(): void
    {
        [, $recipient] = $this->users();

        Sanctum::actingAs($recipient);

        $this->getJson('/api/v1/notification/user-notifications-invalid')
            ->assertNotFound();
    }

    public function test_mark_as_read_marks_one_notification_as_read(): void
    {
        [$sender, $recipient] = $this->users();
        $notification = AdminNotification::create(['type' => 'single', 'from_user_id' => $sender->id, 'to_user_id' => $recipient->id, 'is_read' => false]);

        Sanctum::actingAs($recipient);

        $response = $this->patchJson("/api/v1/notification/{$notification->id}/read");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $notification->id)
            ->assertJsonPath('data.is_read', true);

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'is_read' => true,
        ]);
    }

    public function test_mark_all_as_read_marks_all_notifications_received_by_user(): void
    {
        [$sender, $recipient, $otherUser] = $this->users();
        $first = AdminNotification::create(['type' => 'first', 'from_user_id' => $sender->id, 'to_user_id' => $recipient->id, 'is_read' => false]);
        $second = AdminNotification::create(['type' => 'second', 'from_user_id' => $sender->id, 'to_user_id' => $recipient->id, 'is_read' => false]);
        $other = AdminNotification::create(['type' => 'other', 'from_user_id' => $sender->id, 'to_user_id' => $otherUser->id, 'is_read' => false]);

        Sanctum::actingAs($recipient);

        $response = $this->patchJson("/api/v1/notification/user/{$recipient->id}/read");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data');

        $this->assertDatabaseHas('notifications', ['id' => $first->id, 'is_read' => true]);
        $this->assertDatabaseHas('notifications', ['id' => $second->id, 'is_read' => true]);
        $this->assertDatabaseHas('notifications', ['id' => $other->id, 'is_read' => false]);
    }

    public function test_locked_child_does_not_receive_adult_media_details_in_notifications(): void
    {
        $parent = User::create(['username' => 'parent', 'child_lock_code' => '1234']);
        $child = User::create(['username' => 'child', 'birthdate' => now()->subYears(17)->toDateString(), 'child_of' => $parent->id]);
        $adult = Media::create(['media_title' => ['fr' => 'Adultes'], 'for_youth' => false]);
        AdminNotification::create(['type' => 'media_published', 'to_user_id' => $child->id, 'media_id' => $adult->id]);
        Sanctum::actingAs($child);

        $this->getJson("/api/v1/notification/user/{$child->id}")
            ->assertOk()
            ->assertJsonPath('data.0.media', null);
    }

    /**
     * @return array{0: User, 1: User, 2: User}
     */
    private function users(): array
    {
        return [
            User::create(['email' => 'sender@example.com', 'username' => 'sender', 'password' => 'password']),
            User::create(['email' => 'recipient@example.com', 'username' => 'recipient', 'password' => 'password']),
            User::create(['email' => 'other@example.com', 'username' => 'other', 'password' => 'password']),
        ];
    }
}
