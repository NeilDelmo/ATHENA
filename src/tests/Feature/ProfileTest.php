<?php

use App\Models\ResearchCall;
use App\Models\TopicProposal;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

test('authenticated users can view their Google managed profile', function () {
    $this->withoutVite();

    $user = User::factory()->create([
        'name' => 'Red Spartan Faculty',
        'email' => 'faculty@g.batstate-u.edu.ph',
        'google_id' => 'google-user-123',
        'avatar' => 'https://lh3.googleusercontent.com/a/faculty=s96-c',
    ]);

    $response = $this->actingAs($user)
        ->get('/profile')
        ->assertOk()
        ->assertSeeInOrder(['data-account-profile', $user->avatar, $user->name, $user->email, 'Google account connected'])
        ->assertDontSee('Institutional account')
        ->assertDontSee('Sign out securely')
        ->assertSee('Proposal defaults')
        ->assertSee('Curriculum vitae')
        ->assertSee('Saved documents stay unchanged.')
        ->assertDontSee('Recent proposals')
        ->assertSee('data-confirm-title="Log out of ATHENA?"', false)
        ->assertSee('Profile')
        ->assertSee(route('profile.edit'), false);

    expect(substr_count($response->getContent(), 'action="'.route('logout').'"'))->toBe(1);
});

test('an unlinked profile uses the account initial without claiming a Google connection', function () {
    $this->withoutVite();
    $user = User::factory()->create(['name' => 'Mara Cruz', 'google_id' => null, 'avatar' => null]);

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertOk()
        ->assertSeeInOrder(['data-account-profile', 'data-user-avatar', '>M</span>', $user->name, 'Google account not connected'], false)
        ->assertDontSee('data-user-avatar-image')
        ->assertDontSee('Google account connected');
});

test('profile distinguishes assigned roles from additional workspace access', function () {
    $this->withoutVite();
    Role::findOrCreate('research_head');
    $user = User::factory()->create();
    $user->assignRole('research_head');

    $response = $this->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY])
        ->actingAs($user)->get(route('profile.edit'))->assertOk();

    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());
    $xpath = new DOMXPath($dom);
    $access = $xpath->query('//*[@data-account-profile]//details[summary[contains(., "Account details")]]')->item(0);
    $roles = $xpath->query('.//ul[@aria-label="Roles"]', $access)->item(0);

    expect($roles->textContent)->toContain('Research Head')->not->toContain('Faculty')
        ->and($access->hasAttribute('open'))->toBeFalse()
        ->and($access->textContent)->toContain('Member since', 'Workspace access', 'Research Head', 'Faculty')
        ->and($xpath->query('.//dt[span[contains(., "Current")]]', $access)->item(0)->textContent)->toContain('Faculty');
});

test('the profile shows only the signed-in researcher links', function () {
    $this->withoutVite();
    $user = User::factory()->create();
    $user->researcherProfile()->create([
        'display_name' => 'M. Cruz',
        'orcid' => '0000-0002-1825-0097',
        'scholar_url' => 'https://scholar.google.com/citations?user=local_test',
        'openalex_id' => 'A12345678',
    ]);
    User::factory()->create()->researcherProfile()->create(['openalex_id' => 'A87654321']);

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('M. Cruz')
        ->assertSee('https://orcid.org/0000-0002-1825-0097')
        ->assertSee('https://scholar.google.com/citations?user=local_test')
        ->assertSee('https://openalex.org/A12345678')
        ->assertDontSee('https://openalex.org/A87654321');
});

test('profile credentials cannot be changed or deleted locally', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch('/profile', [])->assertMethodNotAllowed();
    $this->actingAs($user)->delete('/profile')->assertMethodNotAllowed();
});

test('users can save their college from their profile', function () {
    $user = User::factory()->create();
    $college = 'College of Informatics and Computing Sciences';

    $this->actingAs($user)
        ->patch(route('profile.college.update'), ['college' => $college])
        ->assertRedirect()
        ->assertSessionHas('status', 'college-updated');

    expect($user->refresh()->college)->toBe($college);

    $this->withoutVite();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Set your college')
        ->assertSee('value="'.$college.'" selected>CICS · '.$college, false);
});

test('users can save their contact number from their profile', function () {
    $user = User::factory()->create();
    $contactNumber = '09171234567';

    $this->actingAs($user)
        ->patch(route('profile.contact-number.update'), ['contact_number' => $contactNumber])
        ->assertRedirect()
        ->assertSessionHas('status', 'contact-number-updated');

    expect($user->refresh()->contact_number)->toBe($contactNumber);

    $this->withoutVite();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('id="contact_number"', false)
        ->assertSee('value="'.$contactNumber.'"', false);
});

test('users can save their college and contact number together from their profile', function () {
    $this->withoutVite();

    $user = User::factory()->create(['college' => null, 'contact_number' => null]);
    $college = 'College of Informatics and Computing Sciences';
    $contactNumber = '09788978768';

    $response = $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('data-missing-college-reminder', false)
        ->assertSee('href="'.route('profile.edit').'#college"', false);

    if (getenv('ATHENA_EXPORT_COLLEGE_REMINDER') === '1') {
        File::ensureDirectoryExists(storage_path('framework/testing'));
        File::put(storage_path('framework/testing/college-reminder.html'), $response->getContent());
    }

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.details.update'), [
            'college' => $college,
            'contact_number' => $contactNumber,
        ])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('status', 'profile-details-updated');

    expect($user->refresh()->college)->toBe($college)
        ->and($user->contact_number)->toBe($contactNumber);

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertDontSee('data-missing-college-reminder', false);
});

test('missing college reminders appear across workspaces', function (string $role, string $workspace, string $dashboardRoute, ?string $college, string $anchor) {
    $this->withoutVite();
    Role::firstOrCreate(['name' => $role]);
    $user = User::factory()->create(['college' => $college]);
    $user->assignRole($role);

    $this->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => $workspace])
        ->actingAs($user)
        ->get(route($dashboardRoute))
        ->assertOk()
        ->assertSee('data-missing-college-reminder', false)
        ->assertSee('href="'.route('profile.edit').$anchor.'"', false);
})->with([
    'faculty' => ['faculty', User::WORKSPACE_FACULTY, 'faculty.dashboard', null, '#college'],
    'researcher' => ['faculty_researcher', User::WORKSPACE_FACULTY_RESEARCHER, 'faculty.dashboard', null, '#college'],
    'head' => ['research_head', User::WORKSPACE_RESEARCH_HEAD, 'research_head.dashboard', null, '#college'],
    'coordinator' => ['research_coordinator', User::WORKSPACE_RESEARCH_OFFICE, 'research_coordinator.dashboard', null, '#college-locked'],
    'secretary' => ['research_office_secretary', User::WORKSPACE_RESEARCH_SECRETARY, 'research_secretary.dashboard', null, '#college'],
    'empty college' => ['faculty', User::WORKSPACE_FACULTY, 'faculty.dashboard', '', '#college'],
    'whitespace college' => ['faculty', User::WORKSPACE_FACULTY, 'faculty.dashboard', '   ', '#college'],
]);

test('completed colleges hide the missing college reminder', function (string $college) {
    $this->withoutVite();
    Role::firstOrCreate(['name' => 'faculty']);
    $user = User::factory()->create(['college' => $college]);
    $user->assignRole('faculty');

    $this->actingAs($user)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertDontSee('data-missing-college-reminder', false);
})->with([User::COLLEGES['CICS'], 'CICS']);

test('coordinators with no college receive Research Head guidance in every workspace', function () {
    $this->withoutVite();
    Role::firstOrCreate(['name' => 'research_coordinator']);
    Role::firstOrCreate(['name' => 'faculty']);
    $user = User::factory()->create(['college' => null]);
    $user->assignRole(['research_coordinator', 'faculty']);

    $this->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY])
        ->actingAs($user)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Contact the Research Head')
        ->assertSee('href="'.route('profile.edit').'#college-locked"', false)
        ->assertDontSee('href="'.route('profile.edit').'#college"', false);

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Contact the Research Head')
        ->assertSee('id="college-locked" disabled', false);
});

test('contact number must contain exactly 11 digits when provided', function () {
    $user = User::factory()->create(['contact_number' => null]);

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.contact-number.update'), ['contact_number' => '0917ABCDEFG'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('contact_number');

    expect($user->refresh()->contact_number)->toBeNull();
});

test('contact number can be cleared from the profile', function () {
    $user = User::factory()->create(['contact_number' => '09171234567']);

    $this->actingAs($user)
        ->patch(route('profile.contact-number.update'), ['contact_number' => null])
        ->assertRedirect()
        ->assertSessionHas('status', 'contact-number-updated');

    expect($user->refresh()->contact_number)->toBeNull();
});

test('guests cannot update a contact number', function () {
    $this->patch(route('profile.contact-number.update'), [
        'contact_number' => '09171234567',
    ])->assertRedirect(route('login'));
});

test('college must be one of the supported colleges', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.college.update'), ['college' => 'Unsupported College'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('college');

    expect($user->refresh()->college)->toBeNull();
});

test('research coordinators must be removed before changing their college', function () {
    Role::firstOrCreate(['name' => 'research_coordinator']);

    $user = User::factory()->create([
        'college' => User::COLLEGES['CICS'],
    ]);
    $user->assignRole('research_coordinator');

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.college.update'), ['college' => User::COLLEGES['CTE']])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors([
            'college' => 'Remove your Research Coordinator assignment before changing your college.',
        ]);

    expect($user->refresh()->college)->toBe(User::COLLEGES['CICS']);

    $user->removeRole('research_coordinator');

    $this->actingAs($user)
        ->patch(route('profile.college.update'), ['college' => User::COLLEGES['CTE']])
        ->assertRedirect()
        ->assertSessionHas('status', 'college-updated');

    expect($user->refresh()->college)->toBe(User::COLLEGES['CTE']);
});

test('research coordinators see that their college is locked', function () {
    $this->withoutVite();

    Role::firstOrCreate(['name' => 'research_coordinator']);

    $user = User::factory()->create([
        'college' => User::COLLEGES['CICS'],
    ]);
    $user->assignRole('research_coordinator');

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('data-college-locked', false)
        ->assertSee('CICS · '.User::COLLEGES['CICS'])
        ->assertSee('Ask the Research Head to remove your coordinator assignment before changing colleges.')
        ->assertDontSee('data-missing-college-reminder', false)
        ->assertDontSee('action="'.route('profile.college.update').'"', false);
});

test('guests cannot update a college', function () {
    $this->patch(route('profile.college.update'), [
        'college' => 'College of Teacher Education',
    ])->assertRedirect(route('login'));
});

test('long account identities and unavailable avatars remain visible', function () {
    $this->withoutVite();

    $user = User::factory()->create([
        'name' => str_repeat('Long Institutional Name ', 10),
        'email' => str_repeat('long-account-', 12).'@g.batstate-u.edu.ph',
        'avatar' => 'https://example.com/unavailable-profile-photo.jpg',
    ]);

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee($user->name)
        ->assertSee('data-header-account-menu', false)
        ->assertSee('data-user-avatar', false)
        ->assertSee('x-on:error="avatarFailed = true"', false)
        ->assertSee('break-words', false)
        ->assertSee('max-w-[calc(100vw-6rem)]', false);
});

test('account profiles focus on reusable details across workspaces', function (string $role, string $workspace, bool $hasResearchCall) {
    $this->withoutVite();
    Role::firstOrCreate(['name' => $role]);
    $user = User::factory()->create();
    $user->assignRole($role);
    $call = $hasResearchCall ? ResearchCall::create([
        'title' => 'Profile research call',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'academic_year' => '2026-2027',
        'status' => 'open',
    ]) : null;
    TopicProposal::create([
        'user_id' => $user->id,
        'research_call_id' => $call?->id,
        'category_id' => null,
        'title' => 'My profile proposal',
        'status' => 'approved',
    ]);
    $otherUser = User::factory()->create();
    TopicProposal::create([
        'user_id' => $otherUser->id,
        'title' => 'Another account private proposal',
        'status' => 'approved',
    ]);

    $response = $this->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => $workspace])
        ->actingAs($user)->get(route('profile.edit'))->assertOk()
        ->assertSee('Account Profile')
        ->assertSee('Proposal defaults')
        ->assertViewMissing('recentProposals')
        ->assertDontSee('Recent proposals');

    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());
    $profile = (new DOMXPath($dom))->query('//*[@data-account-profile]')->item(0);

    expect($profile->textContent)->not->toContain('My profile proposal', 'Another account private proposal');
})->with([
    'faculty independent' => ['faculty', User::WORKSPACE_FACULTY, false],
    'faculty call' => ['faculty', User::WORKSPACE_FACULTY, true],
    'researcher independent' => ['faculty_researcher', User::WORKSPACE_FACULTY_RESEARCHER, false],
    'researcher call' => ['faculty_researcher', User::WORKSPACE_FACULTY_RESEARCHER, true],
    'head independent' => ['research_head', User::WORKSPACE_RESEARCH_HEAD, false],
    'head call' => ['research_head', User::WORKSPACE_RESEARCH_HEAD, true],
    'office independent' => ['research_coordinator', User::WORKSPACE_RESEARCH_OFFICE, false],
    'office call' => ['research_coordinator', User::WORKSPACE_RESEARCH_OFFICE, true],
    'secretary independent' => ['research_office_secretary', User::WORKSPACE_RESEARCH_SECRETARY, false],
    'secretary call' => ['research_office_secretary', User::WORKSPACE_RESEARCH_SECRETARY, true],
]);

test('users can save reusable proposal and curriculum vitae details', function () {
    $this->withoutVite();
    Role::firstOrCreate(['name' => 'faculty']);
    $user = User::factory()->create([
        'name' => 'Faculty Profile Example',
        'email' => 'profile.example@g.batstate-u.edu.ph',
        'google_id' => 'google-profile-example',
        'avatar' => 'https://lh3.googleusercontent.com/a/profile-example=s96-c',
    ]);
    $user->assignRole('faculty');
    $cvDefaults = [
        'agency' => 'Batangas State University',
        'academic_background' => [[
            'degree' => 'Master of Science',
            'major_field' => 'Computer Science',
            'learning_institution' => 'Batangas State University',
            'status' => 'Graduated',
            'year_start' => '2020',
            'year_end' => '2022',
        ]],
        'specializations' => [['field' => 'Information Systems', 'primary_field' => 'yes']],
    ];

    $this->actingAs($user)
        ->patch(route('profile.details.update'), [
            'college' => User::COLLEGES['CICS'],
            'contact_number' => '09171234567',
            'department' => 'Computer Science Department',
            'professional_title' => 'Asst Prof.',
            'cv_defaults' => $cvDefaults,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($user->refresh()->department)->toBe('Computer Science Department')
        ->and($user->professional_title)->toBe('Asst Prof.')
        ->and($user->cv_defaults)->toEqual($cvDefaults);

    $response = $this->get(route('profile.edit'))->assertOk()
        ->assertSee('Computer Science Department')
        ->assertSee('Information Systems');

    if (getenv('ATHENA_EXPORT_PROFILE_DEFAULTS') === '1') {
        File::ensureDirectoryExists(storage_path('framework/testing'));
        File::put(storage_path('framework/testing/profile-defaults.html'), $response->getContent());
    }
});

test('profile paper defaults validate structured curriculum vitae data', function (array $fields, string $error) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.details.update'), [
            'college' => User::COLLEGES['CICS'],
            ...$fields,
        ])
        ->assertSessionHasErrors($error);
})->with([
    'long department' => [['department' => str_repeat('a', 256)], 'department'],
    'long title' => [['professional_title' => str_repeat('a', 51)], 'professional_title'],
    'unknown CV field' => [['cv_defaults' => ['user_id' => 2]], 'cv_defaults'],
    'invalid academic status' => [['cv_defaults' => ['academic_background' => [['status' => 'Invented']]]], 'cv_defaults.academic_background.0.status'],
    'invalid academic year' => [['cv_defaults' => ['academic_background' => [['year_end' => 'last year']]]], 'cv_defaults.academic_background.0.year_end'],
    'invalid specialization flag' => [['cv_defaults' => ['specializations' => [['primary_field' => 'maybe']]]], 'cv_defaults.specializations.0.primary_field'],
]);

test('saving paper defaults cannot change institutional identity or roles', function () {
    $user = User::factory()->create();
    $name = $user->name;
    $email = $user->email;

    $this->actingAs($user)
        ->patch(route('profile.details.update'), [
            'college' => User::COLLEGES['CICS'],
            'department' => 'Computing',
            'name' => 'Changed identity',
            'email' => 'changed@example.test',
            'roles' => ['research_head'],
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->name)->toBe($name)
        ->and($user->email)->toBe($email)
        ->and($user->getRoleNames())->toBeEmpty();
});

test('optional paper defaults can be cleared without erasing other account details', function () {
    $user = User::factory()->create();
    $college = User::COLLEGES['CICS'];
    $this->actingAs($user)->patch(route('profile.details.update'), [
        'college' => $college,
        'department' => 'Computing',
        'professional_title' => 'Dr.',
        'cv_defaults' => ['agency' => 'Batangas State University'],
    ])->assertSessionHasNoErrors();

    $this->patch(route('profile.details.update'), [
        'college' => $college,
        'department' => null,
        'professional_title' => null,
        'cv_defaults' => ['agency' => null, 'academic_background' => null, 'specializations' => null],
    ])->assertSessionHasNoErrors();

    expect($user->refresh()->department)->toBeNull()
        ->and($user->professional_title)->toBeNull()
        ->and($user->cv_defaults)->toEqual(['agency' => null, 'academic_background' => null, 'specializations' => null])
        ->and($user->college)->toBe($college);
});
