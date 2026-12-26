<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ধাপ ১৪ (ফেজ ১০খ): ওয়েবসাইট CMS ও বাইরের সফটওয়্যারের API টোকেন (database_schema.md §১৪, §১৬)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_pages', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10)->default('page'); // page = মেনুর পাতা, post = নোটিশ/ব্লগ
            $table->string('slug', 120);
            $table->string('title', 200);
            $table->string('excerpt', 300)->nullable();
            $table->mediumText('body')->nullable(); // Markdown
            $table->string('image', 100)->nullable();
            $table->string('seo_title', 200)->nullable();
            $table->string('seo_description', 300)->nullable();
            $table->boolean('in_menu')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('status', 10)->default('draft'); // draft / published
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['type', 'slug']);
            $table->index(['type', 'status', 'published_at']);
        });

        Schema::create('cms_banners', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150)->nullable();
            $table->string('subtitle', 250)->nullable();
            $table->string('image', 100);
            $table->string('link_url', 300)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('cms_faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question', 300);
            $table->text('answer');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('mobile', 20);
            $table->string('email', 150)->nullable();
            $table->text('message');
            $table->string('status', 10)->default('new'); // new / done
            $table->string('ip', 45)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('token_hash', 64)->unique();
            $table->string('token_hint', 4);
            $table->json('abilities');
            $table->json('allowed_ips')->nullable(); // খালি = যেকোনো IP
            $table->boolean('is_active')->default(true);
            $table->date('expires_on')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['api_clients', 'contact_messages', 'cms_faqs', 'cms_banners', 'cms_pages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
