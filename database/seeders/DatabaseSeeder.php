<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->create(['name' => 'Demo Operator', 'email' => 'operator@example.test']);

        // Something real for prod:backup to put in the archive.
        Storage::disk('local')->put('documents/runbook.txt', "Deploy: run prod:check, then migrate, then restart the queue worker.\n");
        Storage::disk('local')->put('documents/contacts.csv', "role,name\non-call,Abdallah Elhasany\n");
        Storage::disk('public')->put('uploads/logo-note.txt', "Public disk sample file.\n");
    }
}
