<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('site_configurations', function (Blueprint $table) {
            $table->text('legal_entity_name')->nullable();
            $table->text('legal_entity_address')->nullable();
            $table->text('legal_registration_number')->nullable();
            $table->text('legal_tax_identifier')->nullable();
            $table->text('legal_mediator_name')->nullable();
            $table->text('legal_mediator_contact')->nullable();
            $table->text('legal_hosting_provider')->nullable();
            $table->text('legal_hosting_contact')->nullable();
            $table->timestamp('legal_profile_verified_at')->nullable();
            $table->foreignId('legal_profile_verified_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $legalFields = [
            'legal_entity_name',
            'legal_entity_address',
            'legal_registration_number',
            'legal_tax_identifier',
            'legal_mediator_name',
            'legal_mediator_contact',
            'legal_hosting_provider',
            'legal_hosting_contact',
            'legal_profile_verified_at',
            'legal_profile_verified_by',
        ];
        $hasConfiguredProfile = DB::table('site_configurations')
            ->where(function ($query) use ($legalFields): void {
                foreach ($legalFields as $field) {
                    $query->orWhereNotNull($field);
                }
            })
            ->exists();
        $hasProfileHistory = DB::table('site_configuration_events')
            ->select(['changed_fields', 'snapshot'])
            ->cursor()
            ->contains(static function (object $event): bool {
                $changedFields = json_decode((string) $event->changed_fields, true) ?? [];
                $snapshot = json_decode((string) $event->snapshot, true) ?? [];

                return in_array('legal_profile_verification', $changedFields, true)
                    || array_key_exists('legal_profile_field_names', $snapshot);
            });

        if ($hasConfiguredProfile || $hasProfileHistory) {
            throw new \RuntimeException(
                'Refusing to delete configured legal identity or its audit history.'
            );
        }

        Schema::table('site_configurations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('legal_profile_verified_by');
            $table->dropColumn([
                'legal_entity_name',
                'legal_entity_address',
                'legal_registration_number',
                'legal_tax_identifier',
                'legal_mediator_name',
                'legal_mediator_contact',
                'legal_hosting_provider',
                'legal_hosting_contact',
                'legal_profile_verified_at',
            ]);
        });
    }
};
