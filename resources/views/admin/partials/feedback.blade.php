@if(session('success'))<p class="card" role="status">{{ session('success') }}</p>@endif
@if(session('error'))<p class="card" role="alert">{{ session('error') }}</p>@endif
@if($errors->any())<div class="card" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
