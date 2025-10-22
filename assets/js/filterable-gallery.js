/**
 * JavaScript for the Filterable Gallery Elementor Pro widget.
 *
 * This script handles category filtering, live search and pagination for the gallery. It sends
 * requests to the WordPress AJAX endpoint defined in the localized `fgep_ajax` object.
 */

(function ($) {
    'use strict';

    /**
     * Perform an AJAX request to fetch gallery items.
     *
     * @param {string} category The category slug to filter by (or 'all').
     * @param {string} search   The search string to filter titles by.
     * @param {number} page     The page number (>= 1).
     */
    function loadItems(term, search, page) {
        // Build the request data object. Include taxonomy and post type so the server
        // knows what to query and how to build the filter bar.
        var data = {
            action: 'fgep_filter_items',
            nonce: fgep_ajax.nonce,
            term: term || 'all',
            search: search || '',
            page: page || 1,
            per_page: fgep_ajax.per_page || 6,
            post_type: fgep_ajax.post_type,
            taxonomy: fgep_ajax.taxonomy,
            meta_key: fgep_ajax.meta_key,
            template_id: fgep_ajax.template_id || 0
        };
        $.ajax({
            url: fgep_ajax.ajax_url,
            method: 'POST',
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('.fgep-container').addClass('loading');
            },
            success: function (response) {
                if (response.success) {
                    // Update terms list in the filter bar.
                    $('.fgep-terms').html(response.data.terms_html);
                    // Replace items and pagination.
                    $('.fgep-container').html(response.data.items_html + response.data.pagination_html);
                } else {
                    $('.fgep-container').html('<p class="fgep-error">' + response.data + '</p>');
                }
            },
            error: function () {
                $('.fgep-container').html('<p class="fgep-error">An unexpected error occurred.</p>');
            },
            complete: function () {
                $('.fgep-container').removeClass('loading');
            }
        });
    }
	
	function getYouTubeEmbedUrl(url) {
		// Regular expression to match YouTube video IDs from various URL formats.
		const regex = /(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:[^\/\n\s]+\/\S+\/|(?:v|e(?:mbed)?)\/|\S*?[?&]v=)|youtu\.be\/)([a-zA-Z0-9_-]{11})/;
		const match = url.match(regex);
		return match ? "https://www.youtube.com/embed/" + match[1] + "?autoplay=1" : null;
	}


    /**
     * Debounce helper to limit how often a function is called during rapid events.
     *
     * @param {Function} func Function to debounce.
     * @param {number} wait   Delay in milliseconds.
     */
    function debounce(func, wait) {
        var timeout;
        return function () {
            var context = this, args = arguments;
            clearTimeout(timeout);
            timeout = setTimeout(function () {
                func.apply(context, args);
            }, wait);
        };
    }

    // Once the DOM is ready, bind event handlers.
    $(document).on('ready', function () {
        // Cache references to frequently used elements.
        var $wrapper = $('.fgep-wrapper');
        if (!$wrapper.length) {
            return;
        }

        // Term filter click handler.
        $wrapper.on('click', '.fgep-terms a', function (e) {
            e.preventDefault();
            var $this = $(this);
            if ($this.hasClass('active')) {
                return;
            }
            // Highlight the active term.
            $this.addClass('active').siblings('a').removeClass('active');
            // Load posts for the selected term and current search.
            var termSlug = $this.data('term');
            var search = $('#fgep-search').val();
            loadItems(termSlug, search, 1);
        });

        // Live search handler (debounced to reduce requests).
        $wrapper.on('keyup', '#fgep-search', debounce(function () {
            var searchTerm = $(this).val();
            var termSlug = $wrapper.find('.fgep-terms a.active').data('term');
            loadItems(termSlug, searchTerm, 1);
        }, 300));

        // Pagination click handler.
        $wrapper.on('click', '.fgep-pagination a', function (e) {
            e.preventDefault();
            var $this = $(this);
            if ($this.hasClass('active')) {
                return;
            }
            var page = parseInt($this.data('page'), 10) || 1;
            var termSlug = $wrapper.find('.fgep-terms a.active').data('term');
            var search = $('#fgep-search').val();
            loadItems(termSlug, search, page);
        });
		
		$wrapper.on('click', '.fgep-reset', function(e) {
			e.preventDefault();
			var $allBtn = $wrapper.find('.fgep-terms a[data-term="all"]');
			if ($allBtn.length) {
				$allBtn.trigger('click');
			}
		});

        // Handle click on items to open modal with video and details.
        $wrapper.on('click', '.fgep-item', function () {
            var $item = $(this);
            var videoUrl = $item.data('video');
            var title = $item.data('title');
            var description = $item.data('description');
            var tags = $item.data('tags');
            // Build modal HTML.
            var modalHtml = '<div class="fgep-modal-overlay"><div class="fgep-modal"><span class="fgep-modal-close" role="button">&times;</span>';
            if (videoUrl) {
                // Attempt to embed video. If it's a YouTube/Vimeo link, use iframe; otherwise use video tag.
                var iframe = '';
                if (videoUrl.match(/(youtube\.com|youtu\.be)/i)) {
					let embedUrl = getYouTubeEmbedUrl(videoUrl);
					if (embedUrl) {
					  iframe = '<div class="fgep-video-wrapper">' +
									 '<iframe src="' + embedUrl + '" frameborder="0" allowfullscreen></iframe>' +
								   '</div>';
					  
					}
                    //iframe = '<div class="fgep-video-wrapper"><iframe src="' + videoUrl + '" frameborder="0" allowfullscreen></iframe></div>';
                } else {
                    iframe = '<video controls src="' + videoUrl + '" class="fgep-video"></video>';
                }
                modalHtml += iframe;
            }
            modalHtml += '<h3 class="fgep-modal-title">' + (title || '') + '</h3>';
            modalHtml += '<p class="fgep-modal-description">' + (description || '') + '</p>';
            if (tags) {
                modalHtml += '<p class="fgep-modal-tags"><svg fill="#7cb3d0" width="26px" height="26px" viewBox="0 0 36 36" version="1.1" preserveAspectRatio="xMidYMid meet" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><g id="SVGRepo_bgCarrier" stroke-width="0"></g><g id="SVGRepo_tracerCarrier" stroke-linecap="round" stroke-linejoin="round"></g><g id="SVGRepo_iconCarrier"> <title>tags-line</title> <path d="M33.16,19.13,19.58,5.55A1.92,1.92,0,0,0,18.21,5H16.12L31.75,20.45,21.22,31.07a1.93,1.93,0,0,0,2.73,0l9.21-9.21a1.93,1.93,0,0,0,0-2.73Z" class="clr-i-outline clr-i-outline-path-1"></path><circle cx="7.81" cy="11.14" r="1.33" class="clr-i-outline clr-i-outline-path-2"></circle><path d="M27.78,19.17,14.2,5.58A1.92,1.92,0,0,0,12.83,5H3.61A1.93,1.93,0,0,0,1.68,6.93v9.22a1.92,1.92,0,0,0,.57,1.36L15.84,31.1a1.93,1.93,0,0,0,2.73,0l9.21-9.21A1.93,1.93,0,0,0,27.78,19.17ZM17.26,29.69,3.69,16.15V7h9.1L26.37,20.48Z" class="clr-i-outline clr-i-outline-path-3"></path> <rect x="0" y="0" width="36" height="36" fill-opacity="0"></rect> </g></svg> ' + tags + '</p>';
            }
            modalHtml += '</div></div>';
            // Append to body and show.
            var $existing = $('.fgep-modal-overlay');
            if ($existing.length) {
                $existing.remove();
            }
            $('body').append(modalHtml);
        });

        // Close modal handler.
        $('body').on('click', '.fgep-modal-close, .fgep-modal-overlay', function (e) {
            // Only close if clicking the overlay or close button.
            if ($(e.target).hasClass('fgep-modal-overlay') || $(e.target).hasClass('fgep-modal-close')) {
                $('.fgep-modal-overlay').remove();
            }
        });

        // Also close modal on escape key press.
        $(document).on('keyup', function (e) {
            if (e.key === "Escape") {
                $('.fgep-modal-overlay').remove();
            }
        });
    });

})(jQuery);