            <section id="comentarios" class="event-detail__section event-comments" aria-labelledby="event-comments-title">
                <header class="event-comments__header">
                    <span id="event-comments-title">Comentarios</span>
                    <strong>{{ $eventComments->count() }}</strong>
                </header>

                @if(session('comment_status'))
                    <div class="event-comments__notice" role="status">{{ session('comment_status') }}</div>
                @endif

                @if($isReadOnly)
                    <p class="event-comments__login">Los comentarios están desactivados mientras el evento permanezca en borrador.</p>
                @elseif(auth()->check())
                    <form method="POST" action="{{ route('events.comments.store', $event) }}" class="event-comment-form">
                        @csrf
                        @include('partials.bbcode-editor', [
                            'id' => 'event-comment-new',
                            'name' => 'comment',
                            'label' => 'Añadir un comentario',
                            'value' => old('comment'),
                            'rows' => 4,
                            'maxlength' => 5000,
                            'required' => true,
                            'placeholder' => 'Escribe tu comentario sobre el evento...',
                        ])
                        @error('comment')
                            <span class="event-comment-form__error">{{ $message }}</span>
                        @enderror
                        <div><button type="submit">Publicar comentario</button></div>
                    </form>
                @else
                    <p class="event-comments__login">
                        <a href="{{ route('login') }}">Inicia sesión</a> para publicar un comentario.
                    </p>
                @endif

                @if($eventComments->isEmpty())
                    <div class="events-empty">
                        <strong>Todavía no hay comentarios</strong>
                        <p>Los comentarios publicados sobre este evento aparecerán aquí.</p>
                    </div>
                @else
                    <div class="event-comments__list">
                        @foreach($commentsByParent->get('root', collect()) as $comment)
                            @include('events.partials.comment', [
                                'comment' => $comment,
                                'commentsByParent' => $commentsByParent,
                                'depth' => 0,
                            ])
                        @endforeach
                    </div>
                @endif
            </section>
