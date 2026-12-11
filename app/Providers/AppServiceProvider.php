<?php

namespace App\Providers;

use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        $this->registerMailLogging();
    }

    private function registerMailLogging(): void
    {
        $recipient = fn (object $notifiable): string => $notifiable instanceof AnonymousNotifiable
            ? json_encode($notifiable->routes)
            : ($notifiable->email ?? get_class($notifiable).'#'.($notifiable->id ?? '?'));

        Event::listen(NotificationSending::class, function (NotificationSending $event) use ($recipient) {
            Log::channel('mail')->info('Notification sending', [
                'notification' => get_class($event->notification),
                'channel' => $event->channel,
                'to' => $recipient($event->notifiable),
                'mailer' => config('mail.default'),
            ]);
        });

        Event::listen(NotificationSent::class, function (NotificationSent $event) use ($recipient) {
            Log::channel('mail')->info('Notification sent', [
                'notification' => get_class($event->notification),
                'channel' => $event->channel,
                'to' => $recipient($event->notifiable),
            ]);
        });

        Event::listen(NotificationFailed::class, function (NotificationFailed $event) use ($recipient) {
            Log::channel('mail')->error('Notification failed', [
                'notification' => get_class($event->notification),
                'channel' => $event->channel,
                'to' => $recipient($event->notifiable),
                'data' => $event->data,
            ]);
        });

        Event::listen(MessageSent::class, function (MessageSent $event) {
            Log::channel('mail')->info('Mail delivered to transport', [
                'subject' => $event->message->getSubject(),
                'to' => array_map(fn ($a) => $a->getAddress(), $event->message->getTo()),
                'mailer' => config('mail.default'),
                'message_id' => $event->sent->getMessageId(),
            ]);
        });

        Event::listen(JobExceptionOccurred::class, function (JobExceptionOccurred $event) {
            Log::channel('mail')->warning('Queued job attempt failed', [
                'job' => $event->job->resolveName(),
                'attempt' => $event->job->attempts(),
                'exception' => get_class($event->exception),
                'message' => $event->exception->getMessage(),
            ]);
        });

        Event::listen(JobFailed::class, function (JobFailed $event) {
            Log::channel('mail')->error('Queued job failed', [
                'job' => $event->job->resolveName(),
                'exception' => get_class($event->exception),
                'message' => $event->exception->getMessage(),
            ]);
        });
    }
}
