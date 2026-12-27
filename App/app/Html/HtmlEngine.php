<?php
namespace App\Html;

use DOMDocument;
use DOMElement;
use DOMText;
use Illuminate\Contracts\View\Engine;
use Illuminate\Support\Str;

// The templates contain only markup. Bind text and quoted attributes through
// DOM nodes so user input never becomes markup or a second template.
final class HtmlEngine implements Engine
{
    public function get($path, array $data = []): string
    {
        $page = basename($path, '.html');
        $values = (new PageData())->make($page, $data);
        $dir = dirname($path);
        $slot = $values['guest'] ? 'guest-page' : 'member-page';
        $html = str_replace('<template data-include="'.$slot.'"></template>',
            file_get_contents($path), file_get_contents("$dir/layout.html"));
        $html = preg_replace_callback('/<template data-include="([a-z-]+)"><\/template>/',
            fn ($m) => in_array($m[1], ['guest-page','member-page']) ? '' :
                file_get_contents("$dir/{$m[1]}.html"), $html);

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($actions = $doc->getElementById('page-actions')) {
            $target = $doc->getElementById('page-buttons');
            while ($actions->firstChild) $target->appendChild($actions->firstChild);
            $actions->parentNode->removeChild($actions);
        }
        $this->bind($doc->documentElement, $values);
        return "<!doctype html>\n".$doc->saveHTML($doc->documentElement);
    }

    private function fill(string $text, array $values): string
    {
        return preg_replace_callback('/\[\[(\w+)\]\]/', static function ($m) use ($values) {
            if (!array_key_exists($m[1], $values)) throw new \LogicException("Unknown field $m[1]");
            $value = $values[$m[1]];
            return is_scalar($value) ? (string)$value : '';
        }, $text);
    }

    private function bind(DOMElement $element, array $values): void
    {
        foreach (iterator_to_array($element->attributes) as $attr) {
            if (str_contains($attr->value, '[[')) {
                $element->setAttribute($attr->name, $this->fill($attr->value, $values));
            }
        }
        $this->attributes($element, $values);
        if ($element->hasAttribute('data-json')) {
            $json = json_encode($values[$element->getAttribute('data-json')],
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
            $element->removeAttribute('data-json');
            $element->appendChild($element->ownerDocument->createTextNode($json));
            return;
        }
        foreach (iterator_to_array($element->childNodes) as $node) {
            if ($node instanceof DOMText && str_contains($node->data, '[[')) {
                $node->data = $this->fill($node->data, $values);
            }
            if (!$node instanceof DOMElement) continue;
            if ($node->tagName !== 'template' || $node->hasAttribute('id')) {
                $this->bind($node, $values);
                continue;
            }

            // Unwrap conditional blocks and repeat a fresh copy for each record.
            $items = [[]];
            if ($node->hasAttribute('data-each')) {
                $items = $values[$node->getAttribute('data-each')];
            } elseif ($node->hasAttribute('data-if')) {
                if (!$values[$node->getAttribute('data-if')]) $items = [];
            } elseif ($node->hasAttribute('data-unless')) {
                if ($values[$node->getAttribute('data-unless')]) $items = [];
            }
            foreach ($items as $item) {
                $fragment = $node->cloneNode(true);
                $this->bind($fragment, $item + $values);
                while ($fragment->firstChild) $element->insertBefore($fragment->firstChild, $node);
            }
            $element->removeChild($node);
        }
    }

    private function attributes(DOMElement $el, array $data): void
    {
        if ($el->tagName === 'form' && $el->getAttribute('method') === 'post') {
            $token = $el->ownerDocument->createElement('input');
            $token->setAttribute('type', 'hidden');
            $token->setAttribute('autocomplete', 'off');
            $token->setAttribute('name', '_token');
            $token->setAttribute('value', csrf_token());
            $el->insertBefore($token, $el->firstChild);
        }
        if ($el->hasAttribute('data-uuid')) {
            $el->setAttribute('value', (string) Str::uuid());
            $el->removeAttribute('data-uuid');
        }
        foreach (['selected','checked','required','bind-open','translate','current','bind-custom','bind-note'] as $key) {
            $attr = 'data-'.$key;
            if (!$el->hasAttribute($attr)) continue;
            $enabled = $data[$el->getAttribute($attr)];
            $el->removeAttribute($attr);
            if (!$enabled) continue;
            [$name, $value] = match ($key) {
                'bind-open' => ['open','open'], 'current' => ['aria-current', 'page'],
                'translate' => ['translate', 'no'],
                'bind-custom' => ['data-custom', ''],
                'bind-note' => ['data-note', $data['note'] ?? ''],
                default => [$key, $key],
            };
            $el->setAttribute($name, $value);
        }
        if (!$el->hasAttribute('data-field')) return;
        $field = $el->getAttribute('data-field');
        $scope = $el->getAttribute('data-scope') ?: null;
        $hint = $el->getAttribute('data-hint');
        $id = $el->getAttribute('id') ?: self::fieldId($scope, $field);
        $el->setAttribute('id', $id);
        if ($scope === session('failedForm') && isset($data['errors'][$field])) {
            $el->setAttribute('aria-invalid', 'true');
            $hint = trim("$hint error-$id");
        }
        if ($hint) $el->setAttribute('aria-describedby', $hint);
        foreach (['field','scope','hint'] as $name) $el->removeAttribute('data-'.$name);
    }

    public static function fieldId(?string $scope, string $field): string
    {
        return $scope ? "$scope-$field" : ($field === 'category' ? 'kind' : $field);
    }
}
