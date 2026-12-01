<?php

// Setup wizard voice: first person, warm, short. Typed out once per part per session.
return [
    'greeting' => [
        'Hi! This will be quick, promise. You only do this once.',
        'We need to set this up so E-Skwela fits your school.',
        'Used E-Skwela before? Drop your preset file here and most of it fills itself in.',
    ],
    'intro' => [
        'connect' => "First, let's see if I can reach the internet from here.",
        'country' => "Tell me where you are and I'll load the right defaults.",
        'type' => "What kind of school is this? I'll suggest what fits.",
        'modules' => 'I already ticked what most schools like yours use.',
        'school' => "Now the fun part: your school's name and logo.",
        'year' => "Let's pin down the school year dates.",
        'levels' => 'Which grade levels do you teach? Just untick the rest.',
        'schedule' => 'When does each grade come in and go home? Breaks too.',
        'rooms' => 'List your rooms so I can warn you when a class is too full.',
        'subjects' => "I added the usual subjects. Let's set how grades are weighted.",
        'staff' => "Who's working with you? Each person gets their own login.",
        'sections' => 'Time to make your sections, the classes your students belong to.',
        'fees' => 'A quick one about fees. Public schools can breeze through.',
        'documents' => 'Which documents should families send when they apply?',
        'email' => "Let's connect an email account so I can send alerts and receipts.",
        'access' => 'The safe settings are already picked. Change only what you need.',
        'data' => 'How long should I keep backups and records? The defaults work for most.',
        'roles' => 'Who leads each department? Pick a preset, then name the heads.',
        'students' => "Here's how students get in. Nothing to fill in, just a quick read.",
        'mobile' => 'Families and staff can use E-Skwela on their phones too.',
        'review' => "Almost done! Here's everything in one place.",
        'done' => "That's it, you did it! Your school is ready.",
    ],
    'skip_typing' => 'Show all',
];
