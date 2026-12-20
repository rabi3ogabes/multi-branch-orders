<?php

use App\Domain\Identity\Enums\Role;
use App\Domain\Notifications\Templates\MessageEvents;
use App\Domain\Notifications\Templates\Models\MessageTemplate;
use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Filament\Resources\MessageTemplates\Pages\CreateMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\EditMessageTemplate;
use App\Filament\Resources\MessageTemplates\Pages\ListMessageTemplates;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

it('sends HQ’s wording in both languages, on every channel that reads the lines', function () {
    MessageTemplate::create(['event' => 'order.accepted', 'lines' => [
        'en' => ['title' => 'Yalla! #{code} is confirmed', 'body_pickup' => '{brand} has it, ready at {time}.'],
        'ar' => ['title' => 'يلا! تم تأكيد #{code}'],
    ]]);

    expect(__('notifications.order.accepted_title', ['code' => 'K7Q4MZ'], 'en'))->toBe('Yalla! #K7Q4MZ is confirmed')
        ->and(__('notifications.order.accepted_body_pickup', ['brand' => 'Burger House', 'time' => '19:45'], 'en'))->toBe('Burger House has it, ready at 19:45.')
        ->and(__('notifications.order.accepted_title', ['code' => 'K7Q4MZ'], 'ar'))->toBe('يلا! تم تأكيد #K7Q4MZ')
        // Lines HQ did not reword keep Sufra's wording.
        ->and(__('notifications.order.accepted_body_delivery', ['brand' => 'B', 'time' => 'T'], 'en'))->toBe('B is preparing your order. It should arrive around T.')
        ->and(__('notifications.order.accepted_body_pickup', ['brand' => 'B', 'time' => 'T'], 'ar'))->toBe('بدأ B بتحضير طلبك، وسيكون جاهزًا للاستلام قرابة T.');
});

it('goes back to Sufra’s wording when switched off or deleted', function () {
    $template = MessageTemplate::create(['event' => 'manager.sla_breach', 'lines' => ['en' => ['title' => 'Late: #{code}']]]);
    expect(__('notifications.manager.sla_breach_title', ['code' => 'A1'], 'en'))->toBe('Late: #A1');

    $template->update(['is_active' => false]);
    expect(__('notifications.manager.sla_breach_title', ['code' => 'A1'], 'en'))->toBe('Order #A1 is running late');

    $template->update(['is_active' => true]);
    $template->delete();
    expect(__('notifications.manager.sla_breach_title', ['code' => 'A1'], 'en'))->toBe('Order #A1 is running late');
});

it('reaches a queue worker that already loaded the old wording', function () {
    expect(__('notifications.order.delivered_title', [], 'en'))->toBe('Enjoy your meal');

    // Saved by another process: this one's loaded lines are stale until the next job.
    DB::table('message_templates')->insert([
        'event' => 'order.delivered', 'lines' => json_encode(['en' => ['title' => 'Bon appétit!']]),
        'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    Cache::forget('message-templates.lines');
    Cache::forever('message-templates.version', 'changed-elsewhere');

    dispatch(function () {
        expect(__('notifications.order.delivered_title', [], 'en'))->toBe('Bon appétit!');
    });
});

describe('admin', function () {
    beforeEach(function () {
        $this->kit = OrderKit::build();
        Filament::setCurrentPanel('admin');
        $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    });

    it('is for HQ admins only', function () {
        $manager = User::factory()->staff(Role::BranchManager, $this->kit->company->id)->create()->refresh();
        $this->actingAs($manager)->get(MessageTemplateResource::getUrl('index'))->assertForbidden();

        $this->actingAs($this->hq)->get(MessageTemplateResource::getUrl('index'))->assertOk()->assertSee(__('message_templates.empty.heading'));
    });

    it('starts from Sufra’s wording and keeps only what HQ changed', function () {
        $this->actingAs($this->hq);

        Livewire::test(CreateMessageTemplate::class)
            ->fillForm(['event' => 'order.on_the_way'])
            ->assertFormSet([
                'lines.en.title' => 'Your order is on its way',
                'lines.en.body' => 'Your {brand} order #{code} has left the restaurant. Arriving around {time}.',
                'lines.ar.title' => 'طلبك في الطريق إليك',
            ])
            ->fillForm(['lines.en.title' => 'On the road with {brand}!'])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = MessageTemplate::sole();
        expect($template->lines)->toBe(['en' => ['title' => 'On the road with {brand}!'], 'ar' => []])
            ->and(__('notifications.order.on_the_way_title', ['brand' => 'Burger House'], 'en'))->toBe('On the road with Burger House!');
    });

    it('refuses a placeholder the message does not have', function () {
        $this->actingAs($this->hq);

        Livewire::test(CreateMessageTemplate::class)
            ->fillForm(['event' => 'order.delivered', 'lines.en.body' => 'Thanks {name}!'])
            ->call('create')
            ->assertHasFormErrors(['lines.en.body']);

        expect(MessageTemplate::count())->toBe(0);
    });

    it('offers each message once', function () {
        $this->actingAs($this->hq);
        MessageTemplate::create(['event' => 'order.delivered', 'lines' => ['en' => ['title' => 'Done']]]);

        Livewire::test(CreateMessageTemplate::class)
            ->fillForm(['event' => 'order.delivered'])
            ->call('create')
            ->assertHasFormErrors(['event']);
    });

    it('edits the Arabic wording and goes back to Sufra’s', function () {
        $this->actingAs($this->hq);
        $template = MessageTemplate::create(['event' => 'order.ready', 'lines' => ['en' => ['title' => 'Come get it']]]);

        Livewire::test(EditMessageTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormSet(['lines.en.title' => 'Come get it', 'lines.ar.title' => 'طلبك جاهز للاستلام'])
            ->fillForm(['lines.ar.title' => 'طلبك #{code} بانتظارك'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($template->refresh()->lines)->toBe(['en' => ['title' => 'Come get it'], 'ar' => ['title' => 'طلبك #{code} بانتظارك']])
            ->and(__('notifications.order.ready_title', ['code' => 'Q1'], 'ar'))->toBe('طلبك #Q1 بانتظارك');

        Livewire::test(ListMessageTemplates::class)->callTableAction('delete', $template);

        expect(MessageTemplate::count())->toBe(0)
            ->and(__('notifications.order.ready_title', [], 'ar'))->toBe('طلبك جاهز للاستلام');
    });

    it('speaks Arabic', function () {
        app()->setLocale('ar');
        $this->actingAs($this->hq);

        expect(MessageTemplateResource::getNavigationLabel())->toBe('قوالب الرسائل');
        foreach (MessageEvents::all() as $event) {
            expect($event->label())->not->toContain('message_templates.');
        }
        app()->setLocale('en');
        foreach (MessageEvents::all() as $event) {
            expect($event->label())->not->toContain('message_templates.');
        }
        expect(MessageEvents::find('order.accepted')?->label())->toBe('Order confirmed');
        app()->setLocale('ar');
        Livewire::test(CreateMessageTemplate::class)
            ->fillForm(['event' => 'order.accepted'])
            ->assertSee('النص لطلبات الاستلام من السيارة')
            ->assertSee('تأكيد الطلب')
            ->assertSee('معاينة');
    });
});
