<?php

namespace App\Modules\Notification\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** ইউজারের নিজের নোটিফিকেশন (বেলে দেখায়, `notifications` টেবিলে থাকে) */
class PanelNotice extends Notification
{
    use Queueable;

    public function __construct(public string $kind, public string $title, public ?string $body = null, public ?string $link = null) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'link' => $this->link];
    }
}
