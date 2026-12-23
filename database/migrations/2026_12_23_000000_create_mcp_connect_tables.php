<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Applications that registered themselves, or that are described by a metadata document.
        Schema::create('mcp_connect_clients', function (Blueprint $table) {
            $table->id();
            $table->string('identifier')->unique();
            $table->string('name');
            $table->json('redirect_uris');
            $table->timestamp('fetched_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // One row per sign-in or personal token: who, and what it may access.
        Schema::create('mcp_connect_connections', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreignId('client_id')->nullable()->constrained('mcp_connect_clients')->cascadeOnDelete();
            $table->string('name');
            $table->json('scopes');
            $table->string('server_access', 16);
            $table->json('server_ids');
            $table->string('user_agent')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('mcp_connect_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('mcp_connect_connections')->cascadeOnDelete();
            $table->string('type', 16);
            $table->char('hash', 64)->unique();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mcp_connect_codes', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 64)->unique();
            $table->foreignId('client_id')->constrained('mcp_connect_clients')->cascadeOnDelete();
            $table->foreignId('connection_id')->constrained('mcp_connect_connections')->cascadeOnDelete();
            $table->text('redirect_uri');
            $table->string('code_challenge', 128);
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_connect_codes');
        Schema::dropIfExists('mcp_connect_tokens');
        Schema::dropIfExists('mcp_connect_connections');
        Schema::dropIfExists('mcp_connect_clients');
    }
};
