<?php

// Only the curated rooms differ from the package config: the addon ships them in
// German, the public demo is in English. Same slugs, so the seeder stays as is.
// Every other key comes from the package (mergeConfigFrom).
return [
    'rooms' => [
        ['slug' => 'community', 'name' => 'General', 'kind' => 'topic', 'icon' => '💬', 'description' => 'The open room: introductions, questions and everything that fits nowhere else.'],
        ['slug' => 'aushilfen', 'name' => 'Stand-in exchange', 'kind' => 'topic', 'icon' => '🔔', 'description' => 'Short-notice stand-ins. Find and offer voices, honestly and without fuss.'],
        ['slug' => 'stimme', 'name' => 'Voice & technique', 'kind' => 'topic', 'icon' => '🎤', 'description' => 'Vocal technique in the choir: warm-ups, register work, intonation, vocal health.'],
        ['slug' => 'chorleitung', 'name' => 'Choir direction', 'kind' => 'topic', 'icon' => '🎯', 'description' => 'For choir directors: method, rehearsal planning, repertoire, organisation.'],
        ['slug' => 'verein', 'name' => 'Club & admin', 'kind' => 'topic', 'icon' => '📋', 'description' => 'Running a choir society, recruiting members, finances and everyday choir life.'],
        ['slug' => 'material', 'name' => 'Material & sheet music', 'kind' => 'topic', 'icon' => '📒', 'description' => 'Sheet music, arrangements, licensing questions and useful material to share.'],
    ],
];
