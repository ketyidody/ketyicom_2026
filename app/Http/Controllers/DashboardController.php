<?php

namespace App\Http\Controllers;

use App\Models\ArchiveImage;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        if (! $request->user()->is_admin) {
            return Inertia::render('Dashboard');
        }

        return Inertia::render('Dashboard', [
            'widgets' => [
                'latestOrders' => $this->latestOrders(),
                'products' => $this->products(),
                'latestMessages' => $this->latestMessages(),
                'unreadMessages' => ContactMessage::where('is_read', false)->count(),
                'stats' => $this->stats(),
                'randomImage' => $this->randomImage(),
            ],
        ]);
    }

    protected function latestOrders(): array
    {
        return Order::latest()
            ->limit(5)
            ->get(['id', 'order_number', 'customer_name', 'total', 'status', 'created_at'])
            ->all();
    }

    protected function products(): array
    {
        return Product::orderBy('stock')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'stock', 'is_available'])
            ->all();
    }

    protected function latestMessages(): array
    {
        return ContactMessage::latest()
            ->limit(5)
            ->get(['id', 'name', 'subject', 'message', 'is_read', 'created_at'])
            ->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'subject' => $m->subject,
                'excerpt' => str($m->message)->squish()->limit(80)->toString(),
                'is_read' => $m->is_read,
                'created_at' => $m->created_at,
            ])
            ->all();
    }

    protected function stats(): array
    {
        $days = 14;
        $since = Carbon::now()->subDays($days - 1)->startOfDay();

        $counts = PageView::where('created_at', '>=', $since)
            ->select(DB::raw('date(created_at) as day'), DB::raw('count(*) as views'))
            ->groupBy('day')
            ->pluck('views', 'day');

        $series = collect(range(0, $days - 1))->map(function ($i) use ($since, $counts) {
            $date = $since->copy()->addDays($i);

            return [
                'label' => $date->format('M j'),
                'views' => (int) ($counts[$date->toDateString()] ?? 0),
            ];
        });

        $weekStart = Carbon::now()->subDays(6)->startOfDay();

        return [
            'viewsToday' => PageView::where('created_at', '>=', Carbon::now()->startOfDay())->count(),
            'views7d' => PageView::where('created_at', '>=', $weekStart)->count(),
            'visitors7d' => PageView::where('created_at', '>=', $weekStart)->distinct('session_id')->count('session_id'),
            'perDay' => $series->all(),
        ];
    }

    protected function randomImage(): ?array
    {
        $image = ArchiveImage::inRandomOrder()->first();

        if (! $image) {
            return null;
        }

        return [
            'id' => $image->id,
            'url' => $image->medium_url,
            'title' => $image->title ?: $image->filename,
            'meta' => collect([
                $image->year && $image->month ? sprintf('%d/%02d', $image->year, $image->month) : $image->year,
                $image->camera ? str_replace('_', ' ', $image->camera) : null,
                $image->film ? str_replace('_', ' ', $image->film) : null,
                $image->location,
            ])->filter()->implode(' · '),
        ];
    }
}
