@extends('backend.layouts.app')
@section('content')
    <div class="row justify-content-center my-5">
        <div class="col-lg-12">

            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            {{-- Advanced product filters --}}
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="ri-filter-3-line me-2"></i> Filter Products</span>
                    @if(request()->anyFilled(['name', 'slug', 'sku', 'category_id', 'brand_id', 'product_type', 'status']))
                        <a href="{{ route('product.index') }}" class="btn btn-sm btn-outline-secondary">
                            <i class="ri-refresh-line"></i> Clear Filters
                        </a>
                    @endif
                </div>
                <div class="card-body">
                    <form method="GET" action="{{ route('product.index') }}" class="row g-2 align-items-end">
                        <div class="col-xl-3 col-lg-3 col-md-4">
                            <label class="form-label mb-1">Name</label>
                            <input type="text" name="name" class="form-control form-control-sm"
                                   placeholder="Product name..." value="{{ $filters['name'] ?? '' }}">
                        </div>
                        <div class="col-xl-3 col-lg-3 col-md-4">
                            <label class="form-label mb-1">Slug</label>
                            <input type="text" name="slug" class="form-control form-control-sm"
                                   placeholder="Product slug..." value="{{ $filters['slug'] ?? '' }}">
                        </div>
                        <div class="col-xl-3 col-lg-3 col-md-4">
                            <label class="form-label mb-1">SKU</label>
                            <input type="text" name="sku" class="form-control form-control-sm"
                                   placeholder="Product or variation SKU..." value="{{ $filters['sku'] ?? '' }}">
                        </div>
                        <div class="col-xl-3 col-lg-3 col-md-4">
                            <label class="form-label mb-1">Category</label>
                            <select name="category_id" class="form-select form-select-sm">
                                <option value="">All Categories</option>
                                @foreach($categories as $id => $name)
                                    <option value="{{ $id }}" {{ (string) ($filters['category_id'] ?? '') === (string) $id ? 'selected' : '' }}>
                                        {{ $name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-3 col-lg-3 col-md-4">
                            <label class="form-label mb-1">Brand</label>
                            <select name="brand_id" class="form-select form-select-sm">
                                <option value="">All Brands</option>
                                @foreach($brands as $id => $name)
                                    <option value="{{ $id }}" {{ (string) ($filters['brand_id'] ?? '') === (string) $id ? 'selected' : '' }}>
                                        {{ $name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-3 col-lg-3 col-md-4">
                            <label class="form-label mb-1">Type</label>
                            <select name="product_type" class="form-select form-select-sm">
                                <option value="">All Types</option>
                                @foreach(\App\Models\Product::PRODUCT_TYPE_LIST as $value => $label)
                                    <option value="{{ $value }}" {{ ($filters['product_type'] ?? '') === $value ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-3 col-lg-3 col-md-4">
                            <label class="form-label mb-1">Status</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="">All Statuses</option>
                                @foreach(\App\Models\Product::STATUS_LIST as $value => $label)
                                    <option value="{{ $value }}" {{ (string) ($filters['status'] ?? '') === (string) $value ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-xl-3 col-lg-3 col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="ri-search-line"></i> Filter
                            </button>
                            <a href="{{ route('product.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mb-3 flex-wrap">
                @can('stock_sync.update')
                    <form action="{{ route('stock-sync.all') }}" method="POST" class="d-inline"
                          data-confirm="Pull all stock from the external stock app and update matching SKUs in the shop?"
                          data-confirm-title="Sync all stock?"
                          data-confirm-icon="question"
                          data-confirm-button="Yes, sync now">
                        @csrf
                        <button type="submit" class="btn theme-button-outline">
                            <i class="fa fa-sync-alt"></i> Sync All Stock
                        </button>
                    </form>
                @endcan
                <a href="{{ route('product.import') }}" class="btn theme-button-outline">
                    <i class="fa fa-upload"></i> Import CSV
                </a>
            </div>
            <div class="table-responsive">
                <table class="table theme-table">
                    <thead>
                    <tr>
                        <th>SL</th>
                        <th>Image</th>
                        <th>Product Name</th>
                        <th>Category</th>
                        <th>Brand</th>
                        <th>SKU</th>
                        <th>Type</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Status</th>
                        <th>Created At</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($products as $product)
                        <tr>
                            <td>{{$loop->iteration}}</td>
                            <td>
                                @if($product->primary_photo)
                                    <img src="{{asset('storage/' . ($product->primary_photo_thumb ?? $product->primary_photo))}}" alt="{{$product->name}}" class="img-thumbnail" style="width: 50px; height: 50px; object-fit: cover;">
                                @else
                                    <div class="bg-secondary d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; border-radius: 4px;">
                                        <i class="fa fa-image text-white"></i>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div>
                                    <strong>{{$product->name}}</strong>
                                    <br>
                                    <small class="text-muted">{{Str::limit($product->short_description, 50)}}</small>
                                </div>
                            </td>
                            <td>
                                @php
                                    $productCategories = $product->categories
                                        ->sortByDesc(static fn ($category) => (int) $category->id === (int) $product->category_id)
                                        ->values();
                                @endphp
                                @if($productCategories->isNotEmpty())
                                    @foreach($productCategories as $category)
                                        <span class="badge {{ (int) $category->id === (int) $product->category_id ? 'bg-info' : 'bg-secondary' }} me-1 mb-1">{{ $category->name }}</span>
                                    @endforeach
                                @elseif($product->category)
                                    <span class="badge bg-info">{{ $product->category->name }}</span>
                                @else
                                    <span class="badge bg-secondary">No Category</span>
                                @endif
                            </td>
                            <td>
                                @if($product->brand)
                                    <span class="badge bg-primary">{{$product->brand->name}}</span>
                                @else
                                    <span class="badge bg-secondary">No Brand</span>
                                @endif
                            </td>
                            <td>
                                @if($product->sku)
                                    <code>{{ $product->sku }}</code>
                                @elseif($product->isVariantProduct())
                                    <span class="text-muted">Per variant</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if($product->product_type === 'simple')
                                    <span class="badge bg-primary">Simple</span>
                                @else
                                    <span class="badge bg-warning">Variant</span>
                                @endif
                            </td>
                            <td>
                                @if($product->isSimpleProduct())
                                    @if($product->sale_price)
                                        <div>
                                            <span class="text-decoration-line-through text-muted">${{$product->price}}</span>
                                            <br>
                                            <span class="text-success fw-bold">${{$product->sale_price}}</span>
                                        </div>
                                    @else
                                        <span class="fw-bold">${{$product->price}}</span>
                                    @endif
                                @else
                                    <span class="text-muted">Variant Pricing</span>
                                @endif
                            </td>
                            <td>
                                @if($product->isSimpleProduct())
                                    @if($product->stock > 0)
                                        <span class="badge bg-success">{{$product->stock}} in stock</span>
                                    @else
                                        <span class="badge bg-danger">Out of stock</span>
                                    @endif
                                @else
                                    @if($product->activeVariations->isNotEmpty())
                                        <div class="d-flex flex-column gap-1">
                                            @foreach($product->activeVariations as $variation)
                                                <div class="d-flex align-items-center gap-1" style="font-size:12px;">
                                                    <span class="text-muted" style="max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $variation->label }}">{{ $variation->label }}</span>:
                                                    @if(($variation->stock ?? 0) > 0)
                                                        <span class="badge bg-success">{{ $variation->stock }}</span>
                                                    @else
                                                        <span class="badge bg-danger">0</span>
                                                    @endif
                                                    @if($variation->sku)
                                                        <code style="font-size:11px;">{{ $variation->sku }}</code>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-muted">No variants</span>
                                    @endif
                                @endif
                            </td>
                            <td>
                                @if($product->status == 1)
                                    <span class="badge bg-success">Active</span>
                                @else
                                    <span class="badge bg-danger">Inactive</span>
                                @endif
                            </td>
                            <td>{{$product->created_at->format('Y-m-d')}}</td>
                            <td>
                                <div class="btn-group" role="group">
                                    <a href="{{route('product.show', $product->id)}}" class="btn btn-sm btn-info">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{route('product.edit', $product->id)}}" class="btn btn-sm btn-warning">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    @can('stock_sync.update')
                                        <form action="{{ route('product.sync-stock', $product->id) }}" method="POST" class="d-inline"
                                              data-confirm="Pull the latest stock for &quot;{{ $product->name }}&quot; from the external stock app?"
                                              data-confirm-title="Sync product stock?"
                                              data-confirm-icon="question"
                                              data-confirm-button="Yes, sync stock">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-secondary" title="Sync stock with external app">
                                                <i class="fas fa-sync-alt"></i>
                                            </button>
                                        </form>
                                    @endcan
                                    <form action="{{route('product.destroy', $product->id)}}" method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this product?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-center">
                {{$products->links()}}
            </div>
        </div>
    </div>
@endsection

