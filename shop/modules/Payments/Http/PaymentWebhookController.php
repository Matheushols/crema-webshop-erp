<?php

declare(strict_types=1);

namespace Crema\Payments\Http;

use App\Support\Money;
use Crema\Ordering\Contracts\PaymentConfirmation;
use Crema\Ordering\Contracts\PaymentRefused;
use Crema\Payments\RecordPayment;
use Crema\Payments\UnknownOrder;
use Crema\Payments\WebhookSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final readonly class PaymentWebhookController
{
    public function __construct(private WebhookSignature $signature, private RecordPayment $record) {}

    public function __invoke(Request $request): JsonResponse
    {
        // Before anything in the body is read.
        if (! $this->signature->accepts((string) $request->header(WebhookSignature::HEADER), $request->getContent(), now())) {
            return $this->refuse(401, 'Invalid signature.');
        }

        $event = json_decode($request->getContent(), true);
        $validator = Validator::make(is_array($event) ? $event : [], [
            'id' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string'],
            'data' => ['required', 'array'],
        ]);

        if ($validator->fails()) {
            return $this->refuse(422, 'Malformed event.');
        }
        if ($validator->getValue('type') !== 'payment.succeeded') {
            return response()->json(['outcome' => 'ignored']);
        }

        $data = Validator::make($validator->validated(), [
            'id' => ['required', 'string'],
            'data.order_number' => ['required', 'string', 'max:35'],
            'data.amount' => ['required', 'string', 'regex:/^\d{1,10}\.\d{2}$/'],
            'data.currency' => ['required', 'in:EUR'],
        ]);

        if ($data->fails()) {
            return $this->refuse(422, 'Malformed event.');
        }

        $text = static fn (string $key): string => is_string($value = $data->getValue($key)) ? $value : '';

        try {
            $outcome = $this->record->handle(new PaymentConfirmation(
                $text('id'), $text('data.order_number'), Money::of($text('data.amount')), now(),
            ));
        } catch (UnknownOrder $error) {
            return $this->refuse(404, $error->getMessage());
        } catch (PaymentRefused $error) {
            return $this->refuse(422, $error->getMessage());
        }

        return response()->json(['outcome' => $outcome->value]);
    }

    private function refuse(int $status, string $message): JsonResponse
    {
        return response()->json(['error' => $message], $status);
    }
}
