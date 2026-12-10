@extends('backend.layouts.app')
@section('title', 'Create Order')
@section('content')
    {{html()->form('POST', route('orders.store'))->id('orderForm')->attribute('novalidate', 'novalidate')->open()}}
        @include('backend.modules.order.partials._form')
    {{html()->form()->close()}}
@endsection
@push('styles')
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        /* Colour theming comes from backend/css/styles.css; only
           the sizing tweak for the taller order fields remains. */
        .select2-container--default .select2-selection--single { height: 44px; }
        .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 42px; }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 42px; }
    </style>
@endpush
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        @php
            $products_for_js = [];
            foreach ($products ?? collect([]) as $p) {
                $variations_for_p = [];
                foreach ($p->activeVariations as $v) {
                    $variations_for_p[] = [
                        'id'    => $v->id,
                        'label' => $v->label,
                        'price' => $v->sale_price ? (float)$v->sale_price : (float)$v->price,
                    ];
                }
                $products_for_js[] = [
                    'id'            => $p->id,
                    'name'          => $p->name,
                    'sku'           => (string) $p->sku,
                    'search'        => trim($p->name . ' ' . $p->sku . ' ' . $p->activeVariations->pluck('sku')->filter()->implode(' ')),
                    'price'         => (isset($p->sale_price) && $p->sale_price > 0) ? (float)$p->sale_price : (float)$p->price,
                    'primary_photo' => $p->primary_photo ? \Illuminate\Support\Facades\Storage::url($p->primary_photo) : null,
                    'is_variant'    => $p->isVariantProduct(),
                    'variations'    => $variations_for_p,
                ];
            }
        @endphp

        // Products data (id, name, price, primary_photo, is_variant, variations)
        const products = @json($products_for_js);

        // Small HTML-escape helper
        function escapeHtml(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        // Thumbnail + name + SKU block shown under the selected product row
        function productInfoHtml(photo, name, sku) {
            var html = '<div class="d-flex align-items-center gap-2" data-product-sku="' + escapeHtml(sku || '') + '">';
            if (photo) {
                html += '<img src="' + photo + '" alt="" class="img-thumbnail" style="max-width:64px" />';
            }
            html += '<div style="line-height:1.35;">';
            if (name) {
                html += '<div class="fw-semibold">' + escapeHtml(name) + '</div>';
            }
            html += '<small class="row-sku" style="opacity:.7;">SKU: ' + (sku ? escapeHtml(sku) : '—') + '</small>';
            html += '</div></div>';
            return html;
        }

        // Variation SKU takes precedence over the product SKU.
        function updateRowSku($row, variationSku) {
            var productSku = $row.find('.row-image [data-product-sku]').attr('data-product-sku') || '';
            var sku = variationSku || productSku;
            $row.find('.row-sku').text('SKU: ' + (sku || '—'));
        }

        // Build options HTML from products array (safe-escaped, with data-photo for Select2)
        var productOptions = (products || []).map(function(p){
            return '<option value="' + p.id + '"'
                + ' data-photo="' + escapeHtml(p.primary_photo || '') + '"'
                + ' data-sku="' + escapeHtml(p.sku || '') + '"'
                + ' data-search="' + escapeHtml(p.search || p.name) + '">'
                + escapeHtml(p.name) + '</option>';
        }).join('');

        // Initialize Select2 with product image thumbnails
        function initProductSelect($select) {
            $select.select2({
                width: '100%',
                placeholder: 'Select Product',
                matcher: function (params, data) {
                    if ($.trim(params.term) === '') return data;

                    var term = params.term.toLowerCase();
                    var element = data.element ? $(data.element) : null;
                    var haystack = ((data.text || '') + ' ' + (element ? (element.attr('data-search') || '') : '')).toLowerCase();

                    return haystack.indexOf(term) > -1 ? data : null;
                },
                templateResult: function(option) {
                    if (!option.id) return option.text;
                    var $el = $(option.element);
                    var photo = $el.attr('data-photo');
                    var sku = $el.attr('data-sku');
                    var $wrap = $('<span style="display:flex;align-items:center;gap:8px;"></span>');
                    if (photo) {
                        $wrap.append('<img src="' + photo + '" style="width:48px;height:48px;object-fit:cover;border-radius:3px;flex-shrink:0;" />');
                    }
                    var $text = $('<span style="display:flex;flex-direction:column;line-height:1.3;"></span>');
                    $text.append($('<span></span>').text(option.text));
                    if (sku) {
                        $text.append($('<small style="opacity:.65;font-size:11px;"></small>').text('SKU: ' + sku));
                    }
                    $wrap.append($text);
                    return $wrap;
                },
                templateSelection: function(option) {
                    if (!option.id) return option.text;
                    var photo = $(option.element).attr('data-photo');
                    if (!photo) return option.text;
                    return $('<span style="display:flex;align-items:center;gap:6px;"><img src="' + photo + '" style="width:26px;height:26px;object-fit:cover;border-radius:2px;" /><span>' + escapeHtml(option.text) + '</span></span>');
                }
            });
        }

        // Delivery costs mapping for calculation
        const DELIVERY_COST = {
            @foreach(\App\Models\Order::deliveryCostList() as $k => $v)
            "{{ $k }}": {{ $v }},
            @endforeach
        };

        let rowIndex = 0;
        let deliveryChargeManual = false;
        let orderTotalManual = false;
        let codManual = false;

        function makeRowHtml(index, custom) {
            const productField = custom
                ? `<input type="text" name="custom_names[]" class="form-control custom-name-input" placeholder="Type any item name…" required>
                   <input type="hidden" name="product_ids[]" value="custom">`
                : `<select name="product_ids[]" class="form-select product-select" required>
                       <option value="">Select Product</option>
                       ${productOptions}
                   </select>`;

            return `
                <div class="product-row mb-2 border p-2" data-index="${index}" data-custom="${custom ? 1 : 0}">
                    <div class="row align-items-center">
                        <div class="col-lg-6">
                            ${productField}
                        </div>
                        <div class="col-lg-2">
                            <input type="number" name="quantities[]" class="form-control quantity-input" value="1" min="1" required />
                        </div>
                        <div class="col-lg-2">
                            <input type="number" name="unit_prices[]" class="form-control unit-price-input" value="0" step="0.01" required />
                        </div>
                        <div class="col-lg-2 text-end">
                            <div class="row-subtotal">0</div>
                        </div>
                    </div>
                    <div class="row mt-2">
                        <div class="col-lg-10">
                            <div class="row-image"></div>
                        </div>
                        <div class="col-lg-2 text-end">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-row-btn">Remove</button>
                        </div>
                    </div>
                    <div class="row mt-2 variation-row" style="display:none">
                        <div class="col-lg-8">
                            <select class="form-select variation-select">
                                <option value="">-- Select Variation --</option>
                            </select>
                        </div>
                    </div>
                    <input type="hidden" name="variation_ids[]" class="variation-id-input" value="">
                    <input type="hidden" name="variation_labels[]" class="variation-label-input" value="">
                </div>
            `;
        }

        function addProductRow(custom) {
            const html = makeRowHtml(rowIndex++, !!custom);
            const $row = $(html);
            $('#product-rows').append($row);
            if (!custom) {
                initProductSelect($row.find('.product-select'));
            }
            return $row;
        }

        function recalcRowSubtotal($row) {
            const qty = parseFloat($row.find('.quantity-input').val()) || 0;
            const unit = parseFloat($row.find('.unit-price-input').val()) || 0;
            const subtotal = (qty * unit);
            $row.find('.row-subtotal').text(subtotal.toFixed(2));
            recalcTotals();
        }

        function recalcTotals(manual = false) {
            let productsTotal = 0;

            if (manual) {
                productsTotal = parseFloat($('#product_total_price').val()) || 0;
            } else {
                $('#product-rows .product-row').each(function () {
                    const subtotal = parseFloat($(this).find('.row-subtotal').text()) || 0;
                    productsTotal += subtotal;
                });
                $('#product_total_price').val(productsTotal.toFixed(2));
            }

            if (!deliveryChargeManual) {
                let deliveryLocation = $('#delivery_location').val();
                let deliveryCharge = 0;
                if (deliveryLocation && DELIVERY_COST.hasOwnProperty(deliveryLocation)) {
                    deliveryCharge = parseFloat(DELIVERY_COST[deliveryLocation]) || 0;
                } else {
                    const firstKey = Object.keys(DELIVERY_COST)[0];
                    deliveryCharge = parseFloat(DELIVERY_COST[firstKey]) || 0;
                }
                $('#delivery_charge').val(deliveryCharge.toFixed(2));
            }

            const deliveryCharge = parseFloat($('#delivery_charge').val()) || 0;
            const paidAmount = parseFloat($('#paid_amount').val()) || 0;

            if (!orderTotalManual) {
                const orderTotal = productsTotal + deliveryCharge;
                $('#order_total').val(orderTotal.toFixed(2));
            }

            const orderTotal = parseFloat($('#order_total').val()) || 0;

            if (!codManual) {
                const cod = orderTotal - paidAmount;
                $('#cod_amount').val(cod.toFixed(2));
            }
        }

        function populateVariationSelect($row, variations, selectedId) {
            const vSelect = $row.find('.variation-select');
            let opts = '<option value="">-- Select Variation --</option>';
            variations.forEach(function(v) {
                var label = v.label + (v.sku ? ' (SKU: ' + v.sku + ')' : '');
                opts += '<option value="' + v.id + '" data-price="' + v.price + '" data-sku="' + escapeHtml(v.sku || '') + '">' + escapeHtml(label) + '</option>';
            });
            vSelect.html(opts);
            $row.find('.variation-row').show();
            if (selectedId) {
                vSelect.val(selectedId);
                const selOpt = vSelect.find('option:selected');
                if (selOpt.val()) {
                    $row.find('.variation-id-input').val(selOpt.val());
                    $row.find('.variation-label-input').val(selOpt.text());
                    const vPrice = parseFloat(selOpt.data('price')) || 0;
                    if (vPrice > 0) $row.find('.unit-price-input').val(vPrice.toFixed(2));
                    updateRowSku($row, selOpt.attr('data-sku') || null);
                }
            }
        }

        // Initial row
        $(document).ready(function () {
            addProductRow();
        });

        // Add row buttons
        $('#add-product-btn').on('click', function () {
            addProductRow();
        });

        $('#add-custom-item-btn').on('click', function () {
            addProductRow(true);
        });

        // Delegate change for product select
        $(document).on('change', '.product-select', function () {
            const $row = $(this).closest('.product-row');
            const productId = $(this).val();
            // Reset variation state
            $row.find('.variation-row').hide();
            $row.find('.variation-id-input').val('');
            $row.find('.variation-label-input').val('');

            if (!productId) {
                $row.find('.unit-price-input').val('0');
                $row.find('.row-image').html('');
                recalcRowSubtotal($row);
                return;
            }

            const prod = products.find(p => p.id === Number(productId));
            if (prod) {
                $row.find('.unit-price-input').val(parseFloat(prod.price).toFixed(2));
                $row.find('.row-image').html(productInfoHtml(prod.primary_photo, prod.name, prod.sku));
                if (prod.is_variant && prod.variations && prod.variations.length > 0) {
                    populateVariationSelect($row, prod.variations, null);
                }
                recalcRowSubtotal($row);
                return;
            }

            // AJAX fallback
            axios.post("{{route('order_dependency')}}", {product_id: productId})
                .then(response => {
                    const price = parseFloat(response?.data?.product?.price) || 0;
                    const photo = response?.data?.product?.primary_photo || '';
                    const name = response?.data?.product?.name || '';
                    const sku = response?.data?.product?.sku || '';
                    const isVariant = response?.data?.product?.is_variant || false;
                    const variations = response?.data?.product?.variations || [];
                    $row.find('.unit-price-input').val(price.toFixed(2));
                    $row.find('.row-image').html(productInfoHtml(photo, name, sku));
                    if (isVariant && variations.length > 0) {
                        populateVariationSelect($row, variations, null);
                    }
                    recalcRowSubtotal($row);
                })
                .catch(() => {
                    $row.find('.unit-price-input').val('0');
                    $row.find('.row-image').html('');
                    recalcRowSubtotal($row);
                });
        });

        // Variation select change — update price + hidden inputs
        $(document).on('change', '.variation-select', function () {
            const $row = $(this).closest('.product-row');
            const selectedOpt = $(this).find('option:selected');
            const variationId = $(this).val();
            if (variationId) {
                const vPrice = parseFloat(selectedOpt.data('price')) || 0;
                $row.find('.variation-id-input').val(variationId);
                $row.find('.variation-label-input').val(selectedOpt.text());
                if (vPrice > 0) $row.find('.unit-price-input').val(vPrice.toFixed(2));
                updateRowSku($row, selectedOpt.attr('data-sku') || null);
            } else {
                $row.find('.variation-id-input').val('');
                $row.find('.variation-label-input').val('');
                updateRowSku($row, null);
            }
            recalcRowSubtotal($row);
        });

        // Quantity / unit price change
        $(document).on('input change', '.quantity-input, .unit-price-input', function () {
            recalcRowSubtotal($(this).closest('.product-row'));
        });

        // Remove row
        $(document).on('click', '.remove-row-btn', function () {
            $(this).closest('.product-row').remove();
            recalcTotals();
        });

        // Delivery location change → reset lock
        $('#delivery_location').on('change', function () {
            deliveryChargeManual = false;
            recalcTotals();
        });

        // Manual delivery charge → lock
        $('#delivery_charge').on('input', function () {
            deliveryChargeManual = true;
            recalcTotals();
        });

        // Manual order total → lock
        $('#order_total').on('input', function () {
            orderTotalManual = true;
            codManual = false;
            const orderTotal = parseFloat($(this).val()) || 0;
            const paidAmount = parseFloat($('#paid_amount').val()) || 0;
            $('#cod_amount').val((orderTotal - paidAmount).toFixed(2));
        });

        // Manual cod → lock
        $('#cod_amount').on('input', function () {
            codManual = true;
        });

        // Paid amount → recalc cod
        $('#paid_amount').on('change input', function () {
            if (!codManual) {
                const orderTotal = parseFloat($('#order_total').val()) || 0;
                const paidAmount = parseFloat($(this).val()) || 0;
                $('#cod_amount').val((orderTotal - paidAmount).toFixed(2));
            }
        });

    </script>

    @include('backend.modules.order.partials.order-form-validation')
@endpush
