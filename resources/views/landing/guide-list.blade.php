<ul class="guides">
    @foreach ($guides as $slug => $item)
        <li>
            <a href="{{ route('guides.show', $slug) }}">{{ $item['title'] }}</a>
            <p>{{ $item['description'] }}</p>
        </li>
    @endforeach
</ul>
