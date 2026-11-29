@props(['value' => null])

<input
    {{ $attributes->merge([
        'type' => 'tel',
        'id' => 'phone',
        'name' => 'phone',
        'class' => 'form-control' . ($errors->has('phone') ? ' is-invalid' : ''),
        'maxlength' => '50',
        'autocomplete' => 'tel',
        'placeholder' => 'Ej. 0412 123 4567 o +58 412 123 4567',
        'aria-describedby' => $attributes->get('id', 'phone') . '-help',
    ]) }}
    value="{{ $value }}"
    data-venezuelan-mobile
>
@error('phone')
    <div class="invalid-feedback">{{ $message }}</div>
@enderror
<div class="form-text" id="{{ $attributes->get('id', 'phone') }}-help">
    Venezuela: 412, 414, 424, 416, 426 o 422 y siete dígitos.
</div>

@pushOnce('scripts', 'venezuelan-mobile-validation')
    <script>
        document.querySelectorAll('[data-venezuelan-mobile]').forEach(function (input) {
            function normalize(value) {
                if (! /^[+0-9\s().-]+$/.test(value)) {
                    return null;
                }
                let number = value.replace(/[\s().-]/g, '');
                if (number.startsWith('+58')) {
                    number = number.slice(1);
                } else if (number.startsWith('0')) {
                    number = '58' + number.slice(1);
                }
                return /^58(?:412|414|424|416|426|422)[0-9]{7}$/.test(number) ? number : null;
            }

            function validate() {
                input.setCustomValidity(input.value === '' || normalize(input.value) !== null
                    ? ''
                    : 'Introduce un celular venezolano válido con operadora 412, 414, 424, 416, 426 o 422 y siete dígitos.');
            }

            input.addEventListener('input', validate);
            input.addEventListener('blur', function () {
                const number = normalize(input.value);
                if (number !== null) {
                    input.value = number;
                }
                validate();
            });
            validate();
        });
    </script>
@endPushOnce
