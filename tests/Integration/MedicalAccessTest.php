<?php

declare(strict_types=1);

namespace FMT\Tests\Integration;

use FMT\Support\Uuid;

/** ACL-01 to ACL-04 and the profile/grant rules, end to end. */
final class MedicalAccessTest extends HttpTestCase
{
    private Browser $owner;
    private Browser $sam;
    private Browser $jordan;
    private string $samProfile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->installOwner();
        $this->sam = $this->inviteAndEnroll($this->owner, 'Sam Adult', 'sam@example.invalid', 'adult');
        $this->jordan = $this->inviteAndEnroll($this->owner, 'Jordan Carer', 'jordan@example.invalid', 'medical_collaborator');
        $this->reauth($this->sam, 'sam@example.invalid');
        $this->sam->get('/medical');
        $this->sam->post('/medical/claim');
        self::assertMatchesRegularExpression('#^/medical/[0-9a-f-]{36}$#', (string) $this->sam->location());
        $this->samProfile = substr((string) $this->sam->location(), 9);
    }

    private function grant(array $fields): void
    {
        $this->reauth($this->sam, 'sam@example.invalid');
        $this->sam->get("/medical/{$this->samProfile}/sharing");
        $this->sam->post("/medical/{$this->samProfile}/sharing", $fields + ['grantee' => Uuid::fromBytes($this->userId('jordan@example.invalid'))]);
        self::assertSame("/medical/{$this->samProfile}/sharing?msg=grants.created", $this->sam->location(), $this->sam->last->body);
    }

    public function testOwnerHasNoMedicalBypass(): void
    {
        // ACL-01: the Owner can't see Sam's profile by URL, in lists, or through the sharing page.
        self::assertSame(404, $this->owner->get("/medical/{$this->samProfile}")->status);
        self::assertSame(404, $this->owner->get("/medical/{$this->samProfile}/sharing")->status);
        self::assertStringNotContainsString('Sam Adult', $this->owner->get('/medical')->body);
        $this->reauth($this->owner, 'alex@example.invalid');
        $this->owner->get('/medical');
        $r = $this->owner->post("/medical/{$this->samProfile}/sharing", ['grantee' => Uuid::fromBytes($this->userId('alex@example.invalid')), 'scope' => 'timeline']);
        self::assertSame(404, $r->status);
        self::assertSame(0, (int) $this->db->one('SELECT COUNT(*) AS n FROM medical_access_grant')['n']);
    }

    public function testMalformedAndUnknownIdsAreNotFound(): void
    {
        self::assertSame(404, $this->owner->get('/medical/not-a-uuid')->status);
        self::assertSame(404, $this->owner->get('/medical/' . Uuid::v7())->status);
        // A real profile the user can't access looks exactly like one that doesn't exist.
        self::assertSame($this->owner->get('/medical/' . Uuid::v7())->body, $this->owner->get("/medical/{$this->samProfile}")->body);
    }

    public function testProfileClaimOnlyEverLinksTheSignedInUser(): void
    {
        // AUTH-02: the claim endpoint takes no user id; extra fields are ignored.
        $this->reauth($this->owner, 'alex@example.invalid');
        $this->owner->get('/medical');
        $this->owner->post('/medical/claim', ['user_id' => Uuid::fromBytes($this->userId('sam@example.invalid'))]);
        $rows = $this->db->all('SELECT user_id FROM person_profile WHERE user_id IS NOT NULL');
        self::assertEqualsCanonicalizing([$this->userId('sam@example.invalid'), $this->userId('alex@example.invalid')], array_column($rows, 'user_id'));
    }

    public function testCollaboratorSeesNothingUntilShared(): void
    {
        self::assertSame(404, $this->jordan->get("/medical/{$this->samProfile}")->status);
        self::assertStringNotContainsString('Sam Adult', $this->jordan->get('/medical')->body);
        // ACL-04: a collaborator has no household or admin access.
        self::assertSame(404, $this->jordan->get('/users')->status);
        self::assertStringNotContainsString('Create my profile', $this->jordan->get('/medical')->body);
        self::assertSame(403, $this->claimAs($this->jordan), 'collaborators cannot create medical profiles');
    }

    private function claimAs(Browser $b): int
    {
        $this->reauth($b, 'jordan@example.invalid');
        $b->get('/medical');
        return $b->post('/medical/claim')->status;
    }

    public function testViewOnlySectionGrant(): void
    {
        $this->grant(['scope' => 'sections', 'sections' => ['allergies', 'medications']]);
        $page = $this->jordan->get("/medical/{$this->samProfile}");
        self::assertSame(200, $page->status);
        self::assertStringContainsString('view only', $page->body);
        self::assertStringContainsString('Allergies', $page->body);
        self::assertStringNotContainsString('Vaccinations', $page->body);

        $jordan = $this->db->one('SELECT * FROM app_user WHERE email = ?', ['jordan@example.invalid']);
        $person = Uuid::toBytes($this->samProfile);
        self::assertTrue($this->app->policy->canMedical($jordan, $person, 'view', 'allergies'));
        self::assertFalse($this->app->policy->canMedical($jordan, $person, 'view', 'vaccinations'));
        self::assertFalse($this->app->policy->canMedical($jordan, $person, 'edit', 'allergies'));
        self::assertFalse($this->app->policy->canMedical($jordan, $person, 'download', 'allergies'));
    }

    public function testGranteeCannotReshareOrManage(): void
    {
        // ACL-02: even an edit grant gives no right to share onward.
        $this->grant(['scope' => 'timeline', 'can_edit' => '1']);
        self::assertSame(404, $this->jordan->get("/medical/{$this->samProfile}/sharing")->status);
        $this->reauth($this->jordan, 'jordan@example.invalid');
        $this->jordan->get('/medical');
        $r = $this->jordan->post("/medical/{$this->samProfile}/sharing", ['grantee' => Uuid::fromBytes($this->userId('alex@example.invalid')), 'scope' => 'timeline']);
        self::assertSame(404, $r->status);
        $grant = $this->db->one('SELECT id FROM medical_access_grant');
        self::assertSame(404, $this->jordan->post("/medical/{$this->samProfile}/sharing/" . Uuid::fromBytes($grant['id']) . '/revoke')->status);
    }

    public function testRevocationIsImmediateAndRecorded(): void
    {
        // ACL-03
        $this->grant(['scope' => 'timeline']);
        self::assertSame(200, $this->jordan->get("/medical/{$this->samProfile}")->status);
        $grant = $this->db->one('SELECT id FROM medical_access_grant');
        $this->sam->get("/medical/{$this->samProfile}/sharing");
        $this->sam->post("/medical/{$this->samProfile}/sharing/" . Uuid::fromBytes($grant['id']) . '/revoke');
        self::assertSame(404, $this->jordan->get("/medical/{$this->samProfile}")->status);
        $feed = $this->db->one("SELECT COUNT(*) AS n FROM sync_change_feed WHERE op = 'access_change'");
        self::assertSame(2, (int) $feed['n'], 'grant and revoke both reach the sync feed');
        self::assertNotNull($this->db->one("SELECT 1 FROM security_audit WHERE event = 'grant_revoke'"));
    }

    public function testExpiredGrantStopsWorking(): void
    {
        $this->grant(['scope' => 'timeline', 'expires_on' => '2026-12-11']);
        self::assertSame(200, $this->jordan->get("/medical/{$this->samProfile}")->status);
        $this->advance(2 * 86400);
        $this->jordan = $this->login('jordan@example.invalid');
        self::assertSame(404, $this->jordan->get("/medical/{$this->samProfile}")->status);
    }

    public function testDeactivatingGranteeRevokesTheirGrants(): void
    {
        $this->grant(['scope' => 'timeline']);
        $this->reauth($this->owner, 'alex@example.invalid');
        $this->owner->get('/users');
        $this->owner->post('/users/' . Uuid::fromBytes($this->userId('jordan@example.invalid')) . '/deactivate');
        self::assertNotNull($this->db->one('SELECT revoked_at FROM medical_access_grant WHERE revoked_at IS NOT NULL'));
    }

    public function testSharingNeedsRecentReauthentication(): void
    {
        $this->advance(11 * 60);
        $this->sam->get('/medical'); // keep the session alive
        $r = $this->sam->get("/medical/{$this->samProfile}/sharing");
        self::assertSame(303, $r->status);
        self::assertStringStartsWith('/reauth?next=', (string) $this->sam->location());
    }

    public function testDependantProfileBelongsToItsRepresentativeOnly(): void
    {
        $this->reauth($this->sam, 'sam@example.invalid');
        $this->sam->get('/medical');
        $this->sam->post('/medical/dependants', ['name' => 'Kid Example', 'basis' => 'parent of a minor']);
        $dep = substr((string) $this->sam->location(), 9);
        self::assertSame(200, $this->sam->get("/medical/{$dep}")->status);
        self::assertSame(404, $this->owner->get("/medical/{$dep}")->status);
        self::assertSame(200, $this->sam->get("/medical/{$dep}/sharing")->status);
    }

    public function testCannotGrantToSelfOrOutsideHousehold(): void
    {
        $this->reauth($this->sam, 'sam@example.invalid');
        $this->sam->get("/medical/{$this->samProfile}/sharing");
        foreach ([Uuid::fromBytes($this->userId('sam@example.invalid')), Uuid::v7(), 'garbage'] as $grantee) {
            self::assertSame(422, $this->sam->post("/medical/{$this->samProfile}/sharing", ['grantee' => $grantee, 'scope' => 'timeline'])->status);
        }
    }
}
