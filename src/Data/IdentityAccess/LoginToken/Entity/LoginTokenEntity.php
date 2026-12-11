<?php

namespace App\Data\IdentityAccess\LoginToken\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'admin_login_token')]
#[ORM\UniqueConstraint(name: 'uniq_admin_login_token_hash', columns: ['token_hash'])]
#[ORM\Index(name: 'idx_admin_login_token_expires', columns: ['expires_at'])]
#[ORM\Index(name: 'idx_admin_login_token_email', columns: ['email'])]
class LoginTokenEntity
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 36)]
        private string $id,
        #[ORM\Column(type: Types::STRING, length: 180)]
        private string $email,
        #[ORM\Column(name: 'token_hash', type: Types::STRING, length: 64)]
        private string $tokenHash,
        #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $expiresAt,
        #[ORM\Column(name: 'code_hash', type: Types::STRING, length: 255)]
        private string $codeHash,
        #[ORM\Column(name: 'failed_attempts', type: Types::INTEGER, options: ['default' => 0])]
        private int $failedAttempts = 0,
        #[ORM\Column(name: 'consumed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?\DateTimeImmutable $consumedAt = null,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getCodeHash(): string
    {
        return $this->codeHash;
    }

    public function getFailedAttempts(): int
    {
        return $this->failedAttempts;
    }

    public function getConsumedAt(): ?\DateTimeImmutable
    {
        return $this->consumedAt;
    }
}
