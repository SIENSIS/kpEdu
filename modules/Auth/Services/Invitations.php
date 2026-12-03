<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;
use Modules\Core\Notifications\RecipientLocale;

/**
 * Invitation links (D-63-01): an account created without a password (the Users module's CSV
 * import) gets an email with a single-use link to choose its first password
 * (`auth/invitation?token=`), valid `Auth.invitationDays` days. The token is a `LinkTokens`
 * identity (`invitation`, stored as a SHA-256 hash); issuing a new one replaces the previous one.
 *
 * - The email goes through `SecurityMailer` (inline, logged without the token), in the
 *   recipient's language (profile, else the site's default: `RecipientLocale`).
 * - "Pending" = an invitation identity exists (used ones are deleted; expired ones stay until a
 *   new one is sent), so "Resend invitation" is offered only to accounts that never used theirs.
 * - Banned or inactive accounts are never sent one.
 */
final class Invitations
{
    public function __construct(private readonly AuthPolicy $policy = new AuthPolicy())
    {
    }

    /**
     * Issues a new link and emails it. False when the account cannot receive one or the email
     * could not be sent (the token is still replaced: an older link no longer works).
     */
    public function send(User $user, ?User $actor = null): bool
    {
        if ($user->isBanned() || ! $user->active || (string) $user->email === '') {
            return false;
        }

        $lifetime = $this->policy->invitationLifetime();
        $token    = (new LinkTokens($this->policy))->issue($user, LinkTokens::INVITATION, $lifetime);
        $days     = intdiv($lifetime, DAY);

        $sent = RecipientLocale::using(RecipientLocale::for($user), static fn (): bool => (new SecurityMailer())->send(
            $user,
            LinkTokens::INVITATION,
            lang('Auth.mail.invitationSubject', [site_name()]),
            'Modules\Auth\Views\emails\invitation',
            [
                'url'      => site_url('auth/invitation') . '?token=' . $token,
                'days'     => $days,
                'site'     => site_name(),
                'username' => (string) $user->username,
            ],
        ));

        security_log('Auth', 'invitation_sent', [
            'user_id'   => $actor !== null ? $actor->id : auth()->id(),
            'resource'  => 'users-users',
            'record_id' => $user->id,
            'summary'   => (string) $user->username,
            'changes'   => ['emailed' => $sent, 'days' => $days],
        ]);

        return $sent;
    }

    /**
     * Whether the account has an invitation it has not used (valid or expired).
     */
    public function pending(int $userId): bool
    {
        return model(UserIdentityModel::class)->where('user_id', $userId)->where('type', LinkTokens::INVITATION)->countAllResults() > 0;
    }

    /**
     * The ids, among the given ones, with a pending invitation.
     *
     * @param list<int> $userIds
     *
     * @return list<int>
     */
    public function pendingAmong(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = model(UserIdentityModel::class)->select('user_id')->whereIn('user_id', $userIds)->where('type', LinkTokens::INVITATION)->findAll();

        return array_values(array_unique(array_map(static fn ($identity): int => (int) $identity->user_id, $rows)));
    }
}
