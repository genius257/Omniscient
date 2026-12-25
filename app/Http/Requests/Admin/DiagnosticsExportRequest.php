<?php

namespace App\Http\Requests\Admin;

use App\Services\Diagnostics\DiagnosticsExport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The diagnostics export options: which libraries (with an item limit and anonymize flag each) and which
 * hand-picked items. Libraries must belong to the chosen server.
 */
class DiagnosticsExportRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $libraryOfServer = Rule::exists('libraries', 'id')->where('media_server_id', $this->integer('server'));

        return [
            'server' => ['required', 'integer', Rule::exists('media_servers', 'id')],
            'libraries' => ['present', 'array'],
            'libraries.*' => ['array:id,included,item_limit,anonymize'],
            'libraries.*.id' => ['required', 'integer', 'distinct', $libraryOfServer],
            'libraries.*.included' => ['required', 'boolean'],
            'libraries.*.item_limit' => ['required', 'integer', 'min:1', 'max:'.DiagnosticsExport::MAX_ITEM_LIMIT],
            'libraries.*.anonymize' => ['required', 'boolean'],
            'items' => ['sometimes', 'array', 'max:100'],
            'items.*' => ['array:rating_key,library_id'],
            'items.*.rating_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,50}$/'],
            'items.*.library_id' => ['required', 'integer', $libraryOfServer],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $included = collect($this->array('libraries'))->contains(fn (mixed $library): bool => is_array($library) && filter_var($library['included'] ?? false, FILTER_VALIDATE_BOOLEAN));

                if (! $included && $this->array('items') === []) {
                    $validator->errors()->add('libraries', __('Include at least one library or add an item.'));
                }
            },
        ];
    }

    /**
     * Options per library id.
     *
     * @return array<int, array{included: bool, item_limit: int, anonymize: bool}>
     */
    public function libraryOptions(): array
    {
        $options = [];

        /** @var array{id: int|string, included: mixed, item_limit: int|string, anonymize: mixed} $library */
        foreach ($this->validated('libraries') as $library) {
            $options[(int) $library['id']] = [
                'included' => filter_var($library['included'], FILTER_VALIDATE_BOOLEAN),
                'item_limit' => (int) $library['item_limit'],
                'anonymize' => filter_var($library['anonymize'], FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $options;
    }

    /**
     * @return list<array{rating_key: string, library_id: int}>
     */
    public function pickedItems(): array
    {
        $items = [];

        /** @var array{rating_key: string, library_id: int|string} $item */
        foreach ($this->validated('items', []) as $item) {
            $items[] = ['rating_key' => $item['rating_key'], 'library_id' => (int) $item['library_id']];
        }

        return $items;
    }
}
