<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('shop_settings', 'installation_mail_imap_enabled')) {
                $table->boolean('installation_mail_imap_enabled')->default(false);
            }
            if (! Schema::hasColumn('shop_settings', 'installation_mail_imap_host')) {
                $table->string('installation_mail_imap_host', 255)->nullable();
            }
            if (! Schema::hasColumn('shop_settings', 'installation_mail_imap_port')) {
                $table->unsignedSmallInteger('installation_mail_imap_port')->nullable();
            }
            if (! Schema::hasColumn('shop_settings', 'installation_mail_imap_encryption')) {
                $table->string('installation_mail_imap_encryption', 16)->nullable();
            }
            if (! Schema::hasColumn('shop_settings', 'installation_mail_imap_username')) {
                $table->string('installation_mail_imap_username', 255)->nullable();
            }
            if (! Schema::hasColumn('shop_settings', 'installation_mail_imap_password')) {
                $table->text('installation_mail_imap_password')->nullable();
            }
            if (! Schema::hasColumn('shop_settings', 'installation_mail_imap_mailbox')) {
                $table->string('installation_mail_imap_mailbox', 120)->nullable();
            }
            if (! Schema::hasColumn('shop_settings', 'installation_mail_imap_password_set_at')) {
                $table->timestamp('installation_mail_imap_password_set_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('shop_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'installation_mail_imap_enabled',
                'installation_mail_imap_host',
                'installation_mail_imap_port',
                'installation_mail_imap_encryption',
                'installation_mail_imap_username',
                'installation_mail_imap_password',
                'installation_mail_imap_mailbox',
                'installation_mail_imap_password_set_at',
            ]);
        });
    }
};
