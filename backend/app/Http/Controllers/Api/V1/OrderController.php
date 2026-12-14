<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Event;
use App\Models\Order;
use App\Services\Order\OrderService;
use App\Services\Order\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function __construct(
        private readonly ReservationService $reservations,
        private readonly OrderService $orders,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with('event.venue')
            ->withCount('items')
            ->orderByDesc('id')
            ->cursorPaginate(20);

        return OrderResource::collection($orders);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $event = Event::query()->where('uuid', $data['event'])->firstOrFail();

        $order = $this->reservations->reserve($request->user(), $event, $data['items']);

        return OrderResource::make($this->loadDetails($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return OrderResource::make($this->loadDetails($order));
    }

    public function cancel(Order $order): OrderResource
    {
        Gate::authorize('cancel', $order);

        return OrderResource::make($this->loadDetails($this->orders->cancel($order)));
    }

    private function loadDetails(Order $order): Order
    {
        return $order->load([
            'event.venue',
            'items' => fn ($q) => $q->orderBy('id'),
            'items.ticketType',
            'payments' => fn ($q) => $q->orderByDesc('id'),
        ]);
    }
}
