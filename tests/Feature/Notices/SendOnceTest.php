<?php

declare(strict_types=1);

use App\Domain\Notices\SendOnce;
use App\Models\User;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->person = User::factory()->create();
    $this->job = Mockery::mock(Job::class);
    $this->job->allows('uuid')->andReturn('0b1d3a52-0000-4000-8000-000000000001');
    $this->notice = new class extends Notification
    {
        /**
         * @return list<string>
         */
        public function via(object $notifiable): array
        {
            return ['mail'];
        }
    };
});

it('sends a job’s notice to a person once, however often the job runs', function (): void {
    Notifications::fake();

    app(SendOnce::class)->to($this->job, $this->person, $this->notice);
    app(SendOnce::class)->to($this->job, $this->person, $this->notice);

    Notifications::assertSentToTimes($this->person, $this->notice::class, 1);
});

it('sends again on the job’s retry when the send failed', function (): void {
    $failing = new class extends Notification
    {
        /**
         * @return list<string>
         */
        public function via(object $notifiable): array
        {
            throw new RuntimeException('The mail server is away.');
        }
    };

    expect(fn () => app(SendOnce::class)->to($this->job, $this->person, $failing))->toThrow(RuntimeException::class);

    Notifications::fake();
    app(SendOnce::class)->to($this->job, $this->person, $this->notice);

    Notifications::assertSentToTimes($this->person, $this->notice::class, 1);
});
