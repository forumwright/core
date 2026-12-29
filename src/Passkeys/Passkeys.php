<?php

namespace Forumwright\Passkeys;

use Closure;
use Cose\Algorithm\Manager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\RSA\RS256;
use Forumwright\Access\AuditLog;
use Forumwright\Mail\ConfirmNewEmail;
use Forumwright\Models\Passkey;
use Forumwright\Models\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AttestationStatement\PackedAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CollectedClientData;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Asking a browser for a passkey and checking its answer. The cryptography is webauthn-lib's; what's ours is what we ask, that
 * each question is answered once, in time, by the session and for the purpose it was asked for, and which passkey it is.
 */
final class Passkeys
{
    /** Instead of the password and everything after it. */
    public const SIGN_IN = 'sign-in';

    /** After the password, in place of a code. */
    public const STEP = 'step';

    /** Signed in, to prove a change on the two-factor page. */
    public const PROVE = 'prove';

    private const NEW = 'new';

    public const MOST = 20;

    private const MINUTES = 5;

    /** Questions open at once in one session: a few tabs. */
    private const OPEN = 10;

    private const ASKED = 'passkeys.asked';

    private ?SerializerInterface $serializer = null;

    public function __construct(private readonly ConnectionInterface $db, private readonly Repository $cache, private readonly AuditLog $audit) {}

    /** @return Collection<int, Passkey> */
    public function of(User $user): Collection
    {
        return Passkey::query()->where('user_id', $user->id)->orderBy('id')->get();
    }

    /** How many members have one. */
    public function owners(): int
    {
        return User::query()->whereNull('anonymized_at')->whereIn('id', Passkey::query()->select('user_id'))->count();
    }

    /** How many members have passkeys, no app, and so only recovery codes once the community has another address. */
    public function onlyHere(): int
    {
        return User::query()->whereNull('app_authentication_secret')->whereNull('anonymized_at')->whereIn('id', Passkey::query()->select('user_id'))->count();
    }

    /** Is there anything to sign in with? While they aren't offered and nobody has one, no page shows a button and no answer is read. */
    public function inUse(): bool
    {
        return Site::id() !== null && (Site::offered() || Passkey::query()->exists());
    }

    /** Is there anything to tell this member about passkeys? */
    public function concern(User $user): bool
    {
        return Site::offered() || $this->has($user);
    }

    public function has(User $user): bool
    {
        return Passkey::query()->where('user_id', $user->id)->exists();
    }

    /**
     * What the browser needs to ask for a passkey. With a member, only theirs will do; without, we ask for no name and say
     * nothing about who has one.
     *
     * @return array<string, mixed>
     */
    public function ask(string $for, ?User $user = null): array
    {
        $allow = $user === null ? [] : $this->of($user)->filter->worksHere()->map(fn (Passkey $p) => $this->record($p)->getPublicKeyCredentialDescriptor())->values()->all();

        return $this->forBrowser(PublicKeyCredentialRequestOptions::create($this->challenge($for, $user), Site::id(), $allow,
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED, self::MINUTES * 60000));
    }

    /**
     * Whose passkey this is, once everything about the answer is right.
     *
     * @throws Refused
     */
    public function check(string $answer, string $for, ?User $user = null): Passkey
    {
        $credential = $this->read($answer);
        $said = $credential->response;
        if (! $said instanceof AuthenticatorAssertionResponse) {
            throw Refused::because('not an answer to this question');
        }
        $this->asked($said->clientDataJSON, $for, $user);

        $old = null;
        $passkey = $this->db->transaction(function () use ($credential, $said, $user, &$old): ?Passkey {
            $passkey = Passkey::query()->where('credential_hash', hash('sha256', $credential->rawId))->lockForUpdate()->first();
            if ($passkey === null || ($user !== null && $passkey->user_id !== $user->id)) {
                throw Refused::because('unknown passkey');
            }
            $record = $this->record($passkey);
            try {
                $this->checks(fn (CeremonyStepManagerFactory $f) => AuthenticatorAssertionResponseValidator::create($f->requestCeremony())->check($record, $said,
                    PublicKeyCredentialRequestOptions::create($said->clientDataJSON->challenge, (string) Site::id(), [], PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED),
                    (string) Site::id(), $user === null ? null : $record->userHandle));
            } catch (OldNumber) {
                $old = $passkey; // the number we have stays: a later, higher one works again

                return null;
            }
            $passkey->forceFill(['record' => $this->serializer()->serialize($record, 'json'), 'last_used_at' => now()])->save();

            return $passkey;
        });
        if ($passkey === null) {
            $this->audit->record(null, 'user.passkey_refused', 'user', $old?->user_id, ['passkey' => $old?->name]);
            throw Refused::because('its counter did not go up', 'old_number');
        }

        return $passkey;
    }

    /**
     * What the browser needs to make a new one.
     *
     * @return array<string, mixed>
     */
    public function askNew(User $user): array
    {
        $theirs = $this->of($user)->map(fn (Passkey $p) => $this->record($p));
        // One random number per member, the same for all of theirs: their device then keeps one entry for this site. It says
        // nothing about them, and nothing here depends on APP_KEY.
        $handle = $theirs->first()->userHandle ?? random_bytes(32);

        return $this->forBrowser($this->creation($user, $this->challenge(self::NEW, $user, $handle), $handle, $theirs->map->getPublicKeyCredentialDescriptor()->values()->all()));
    }

    /**
     * The new passkey, checked but not saved.
     *
     * @throws Refused
     */
    public function make(User $user, string $answer, ?string $browser): Passkey
    {
        $credential = $this->read($answer);
        $said = $credential->response;
        if (! $said instanceof AuthenticatorAttestationResponse) {
            throw Refused::because('not a new passkey', 'not_made');
        }
        $handle = $this->asked($said->clientDataJSON, self::NEW, $user, 'not_made');
        $record = $this->checks(fn (CeremonyStepManagerFactory $f) => AuthenticatorAttestationResponseValidator::create($f->creationCeremony())
            ->check($said, $this->creation($user, $said->clientDataJSON->challenge, $handle), (string) Site::id()), 'not_made');
        [$device, $name] = Device::guess($browser, $record->transports, json_decode($answer, true)['authenticatorAttachment'] ?? null);

        return (new Passkey)->forceFill(['user_id' => $user->id, 'name' => $name, 'device' => $device, 'site' => Site::id(),
            'credential_hash' => hash('sha256', $record->publicKeyCredentialId), 'record' => $this->serializer()->serialize($record, 'json')]);
    }

    /** @param list<PublicKeyCredentialDescriptor> $not */
    private function creation(User $user, string $challenge, string $handle, array $not = []): PublicKeyCredentialCreationOptions
    {
        return PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create(ConfirmNewEmail::site(), (string) Site::id()),
            PublicKeyCredentialUserEntity::create('@'.$user->handle, $handle, $user->display_name),
            $challenge,
            [PublicKeyCredentialParameters::createPk(ES256::ID), PublicKeyCredentialParameters::createPk(RS256::ID)],
            AuthenticatorSelectionCriteria::create(null, AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED, AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE, $not, self::MINUTES * 60000);
    }

    private function challenge(string $for, ?User $user, string $handle = ''): string
    {
        $challenge = random_bytes(32);
        $open = array_filter((array) session(self::ASKED, []), fn ($q) => is_array($q) && $q['until'] >= now()->getTimestamp());
        $open[hash('sha256', $challenge)] = ['for' => $for, 'user' => $user?->id, 'handle' => base64_encode($handle), 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()];
        session([self::ASKED => array_slice($open, -self::OPEN, null, true)]);

        return $challenge;
    }

    /**
     * We asked this, in this session, for this, not long ago, and it's answered for the first time.
     *
     * @return string the member's number for their device, when a new passkey was asked for
     */
    private function asked(CollectedClientData $said, string $for, ?User $user, string $message = 'wrong'): string
    {
        $key = hash('sha256', $said->challenge);
        $open = (array) session(self::ASKED, []);
        $q = $open[$key] ?? null;
        unset($open[$key]);
        session([self::ASKED => $open]);
        if (! is_array($q) || $q['until'] < now()->getTimestamp()) {
            throw Refused::because('not asked here, or too long ago', 'late');
        }
        if ($q['for'] !== $for || $q['user'] !== $user?->id) {
            throw Refused::because('asked for something else', $message);
        }
        // Two requests at the same moment both still see it in the session: only one gets past this.
        if (! $this->cache->add('passkey-answered:'.$key, 1, self::MINUTES * 60 + 60)) {
            throw Refused::because('answered already', 'late');
        }
        // From inside another site's frame. The library lets it through when the browser doesn't say whose.
        if ($said->crossOrigin) {
            throw Refused::because('from inside another site', $message);
        }

        return (string) base64_decode((string) $q['handle'], true);
    }

    /**
     * @template T
     *
     * @param  Closure(CeremonyStepManagerFactory): T  $do
     * @return T
     */
    private function checks(Closure $do, string $message = 'wrong'): mixed
    {
        if (Site::id() === null) {
            throw Refused::because('this address can’t have passkeys', $message);
        }
        $f = new CeremonyStepManagerFactory;
        $f->setAllowedOrigins(Site::origins());
        $f->setAttestationStatementSupportManager(self::formats());
        $f->setCounterChecker(new OldNumber);
        try {
            return $do($f);
        } catch (OldNumber $e) {
            throw $e;
        } catch (Throwable $e) {
            throw Refused::because($e::class.': '.$e->getMessage(), $message);
        }
    }

    private function read(string $answer): PublicKeyCredential
    {
        if (! $this->inUse()) { // before anything of the library sees it
            throw Refused::because('passkeys aren’t in use here');
        }
        if (strlen($answer) > 20000) {
            throw Refused::because('too long');
        }
        try {
            return $this->serializer()->deserialize($answer, PublicKeyCredential::class, 'json');
        } catch (Throwable $e) {
            throw Refused::because('unreadable: '.$e::class);
        }
    }

    private function record(Passkey $passkey): CredentialRecord
    {
        return $this->serializer()->deserialize($passkey->record, CredentialRecord::class, 'json');
    }

    /** @return array<string, mixed> */
    private function forBrowser(object $options): array
    {
        return (array) $this->serializer()->normalize($options, 'json', [AbstractObjectNormalizer::SKIP_NULL_VALUES => true]);
    }

    private function serializer(): SerializerInterface&NormalizerInterface&DenormalizerInterface
    {
        /** @var SerializerInterface&NormalizerInterface&DenormalizerInterface $s */
        $s = $this->serializer ??= (new WebauthnSerializerFactory(self::formats()))->create();

        return $s;
    }

    /** We ask for no proof of who made the device. Some browsers send the passkey's own signature all the same ("packed"). */
    private static function formats(): AttestationStatementSupportManager
    {
        return new AttestationStatementSupportManager([new NoneAttestationStatementSupport, new PackedAttestationStatementSupport(Manager::create()->add(ES256::create(), RS256::create()))]);
    }
}
