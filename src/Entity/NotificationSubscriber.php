<?php

namespace App\Entity;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Repository\NotificationSubscriberRepository;

/**
 * Class NotificationSubscriber
 *
 * Entity object for mapping database table
 *
 * @package App\Entity
 */
#[ORM\Table(name: 'notifications_subscribers')]
#[ORM\Index(name: 'notifications_subscribers_status_idx', columns: ['status'])]
#[ORM\Index(name: 'notifications_subscribers_user_id_idx', columns: ['user_id'])]
#[ORM\Entity(repositoryClass: NotificationSubscriberRepository::class)]
class NotificationSubscriber
{
    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $endpoint = null;

    #[ORM\Column(length: 255)]
    private ?string $publicKey = null;

    #[ORM\Column(length: 255)]
    private ?string $authToken = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $subscribed_time = null;

    #[ORM\Column(length: 255)]
    private ?string $status = null;

    #[ORM\ManyToOne(inversedBy: 'notificationSubscribers')]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    /**
     * Get database ID of the notification subscriber
     *
     * @return int|null The database ID of the notification subscriber or null if not found
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * Get endpoint of the notification subscriber
     *
     * @return string|null The endpoint of the notification subscriber or null if not found
     */
    public function getEndpoint(): ?string
    {
        return $this->endpoint;
    }

    /**
     * Set endpoint of the notification subscriber
     *
     * @param string $endpoint The endpoint of the notification subscriber
     *
     * @return static The notification subscriber object
     */
    public function setEndpoint(string $endpoint): static
    {
        $this->endpoint = $endpoint;

        return $this;
    }

    /**
     * Get public key of the notification subscriber
     *
     * @return string|null The public key of the notification subscriber or null if not found
     */
    public function getPublicKey(): ?string
    {
        return $this->publicKey;
    }

    /**
     * Set public key of the notification subscriber
     *
     * @param string $publicKey The public key of the notification subscriber
     *
     * @return static The notification subscriber object
     */
    public function setPublicKey(string $publicKey): static
    {
        $this->publicKey = $publicKey;

        return $this;
    }

    /**
     * Get auth token of the notification subscriber
     *
     * @return string|null The auth token of the notification subscriber or null if not found
     */
    public function getAuthToken(): ?string
    {
        return $this->authToken;
    }

    /**
     * Set auth token of the notification subscriber
     *
     * @param string $authToken The auth token of the notification subscriber
     *
     * @return static The notification subscriber object
     */
    public function setAuthToken(string $authToken): static
    {
        $this->authToken = $authToken;

        return $this;
    }

    /**
     * Get subscribed time of the notification subscriber
     *
     * @return DateTimeImmutable|null The subscribed time of the notification subscriber or null if not found
     */
    public function getSubscribedTime(): ?DateTimeImmutable
    {
        return $this->subscribed_time;
    }

    /**
     * Set subscribed time of the notification subscriber
     *
     * @param DateTimeInterface|null $subscribed_time The subscribed time of the notification subscriber
     *
     * @return static The notification subscriber object
     */
    public function setSubscribedTime(?DateTimeInterface $subscribed_time): static
    {
        $this->subscribed_time = $subscribed_time !== null ? DateTimeImmutable::createFromInterface($subscribed_time) : null;

        return $this;
    }

    /**
     * Get status of the notification subscriber
     *
     * @return string|null The status of the notification subscriber or null if not found
     */
    public function getStatus(): ?string
    {
        return $this->status;
    }

    /**
     * Set status of the notification subscriber
     *
     * @param string $status The status of the notification subscriber
     *
     * @return static The notification subscriber object
     */
    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * Get user associated with the subscriber
     *
     * @return User|null The user associated with the subscriber or null if not found
     */
    public function getUser(): ?User
    {
        return $this->user;
    }

    /**
     * Set user associated with the subscriber
     *
     * @param User $user The user associated with the subscriber
     *
     * @return static The subscriber object
     */
    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }
}
