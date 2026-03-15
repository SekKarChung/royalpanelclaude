/**
 * Modern Blog JavaScript - Enhanced Search, Filters, and Interactions
 * Features: Search, Category Filter, Sort, View Toggle, Share Modal, Pagination Jump
 */

(function() {
    'use strict';

    // DOM Elements (populated after DOMContentLoaded)
    let blogSearch;
    let categoryFilter;
    let sortFilter;
    let resultsCount;
    let blogPosts;
    let viewButtons;
    let shareButtons;
    let clearFilterButtons;
    let pageJumpSelect;

    // State
    let allPosts = [];
    let filteredPosts = [];
    let currentView = 'grid';
    let searchTerm = '';
    let selectedCategory = '';
    let sortOption = 'newest';

    // Initialize
    document.addEventListener('DOMContentLoaded', function() {
        cacheDom();
        initializeBlog();
        setupEventListeners();
    });

    function cacheDom() {
        blogSearch = document.getElementById('blog-search');
        categoryFilter = document.getElementById('category-filter');
        sortFilter = document.getElementById('sort-filter');
        resultsCount = document.getElementById('results-count');
        blogPosts = document.getElementById('blog-posts');
        viewButtons = document.querySelectorAll('.view-btn');
        shareButtons = document.querySelectorAll('.share-btn');
        clearFilterButtons = document.querySelectorAll('.clear-filters-btn');
        pageJumpSelect = document.getElementById('page-jump');
    }

    function initializeBlog() {
        // Get all posts
        allPosts = Array.from(document.querySelectorAll('.blog-post-card'));
        filteredPosts = [...allPosts];
        searchTerm = blogSearch ? blogSearch.value.toLowerCase().trim() : '';
        selectedCategory = categoryFilter ? (categoryFilter.value || '').toLowerCase().trim() : '';
        sortOption = sortFilter ? (sortFilter.value || 'newest') : 'newest';
        
        // Set initial view state
        const activeViewBtn = document.querySelector('.view-btn.active');
        if (activeViewBtn) {
            currentView = activeViewBtn.dataset.view;
            updateGridView();
        }

        applyFilters();
    }

    function setupEventListeners() {
        // Search functionality
        if (blogSearch) {
            blogSearch.addEventListener('input', debounce(handleSearch, 300));
            blogSearch.addEventListener('keydown', preventSearchSubmit);
        }

        // Filter functionality
        if (categoryFilter) {
            categoryFilter.addEventListener('change', handleCategoryFilter);
        }

        if (sortFilter) {
            sortFilter.addEventListener('change', handleSort);
        }

        // View toggle
        viewButtons.forEach(btn => {
            btn.addEventListener('click', handleViewToggle);
        });

        // Share functionality
        shareButtons.forEach(btn => {
            btn.addEventListener('click', handleShare);
        });

        // Clear filters
        if (clearFilterButtons && clearFilterButtons.length) {
            clearFilterButtons.forEach(btn => {
                btn.addEventListener('click', function(event) {
                    event.preventDefault();
                    clearAllFilters();
                });
            });
        }

        // Page jump
        if (pageJumpSelect) {
            pageJumpSelect.addEventListener('change', handlePageJump);
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', handleKeyboardShortcuts);
    }

    function handleSearch() {
        searchTerm = blogSearch.value.toLowerCase().trim();
        applyFilters();
    }

    function handleCategoryFilter() {
        selectedCategory = (categoryFilter.value || '').toLowerCase().trim();
        applyFilters();
    }

    function handleSort() {
        sortOption = sortFilter.value || 'newest';
        applyFilters();
    }

    function applyFilters() {
        filteredPosts = allPosts.filter(post => {
            const title = (post.dataset.title || '').toLowerCase();
            const content = post.textContent.toLowerCase();
            const matchesSearch = !searchTerm ||
                title.includes(searchTerm) ||
                content.includes(searchTerm);

            const categoryData = post.dataset.category || '';
            const categories = categoryData
                .split(',')
                .map(cat => cat.trim())
                .filter(Boolean);
            const matchesCategory = !selectedCategory ||
                categories.some(cat => cat === selectedCategory);

            return matchesSearch && matchesCategory;
        });

        sortFilteredPosts();

        allPosts.forEach(post => {
            post.style.display = 'none';
        });

        if (blogPosts) {
            filteredPosts.forEach(post => {
                post.style.display = 'flex';
                blogPosts.appendChild(post);
            });
        } else {
            filteredPosts.forEach(post => {
                post.style.display = 'flex';
            });
        }

        updateResultsCount();
        showNoResultsMessage();
    }

    function sortFilteredPosts() {
        const sorted = [...filteredPosts];
        switch (sortOption) {
            case 'oldest':
                sorted.sort((a, b) => {
                    const dateA = new Date(a.dataset.date || 0);
                    const dateB = new Date(b.dataset.date || 0);
                    return dateA - dateB;
                });
                break;
            case 'title':
                sorted.sort((a, b) => {
                    const titleA = (a.dataset.title || '').toLowerCase();
                    const titleB = (b.dataset.title || '').toLowerCase();
                    if (titleA < titleB) return -1;
                    if (titleA > titleB) return 1;
                    return 0;
                });
                break;
            case 'newest':
            default:
                sorted.sort((a, b) => {
                    const dateA = new Date(a.dataset.date || 0);
                    const dateB = new Date(b.dataset.date || 0);
                    return dateB - dateA;
                });
                break;
        }
        filteredPosts = sorted;
    }

    function updateResultsCount() {
        if (resultsCount) {
            const count = filteredPosts.length;
            const label = count === 1 ? 'Article Available' : 'Articles Available';
            resultsCount.textContent = count;
            
            // Update the label if it exists
            const statsLabel = document.querySelector('.stats-label');
            if (statsLabel) {
                statsLabel.textContent = label;
            }
        }
    }

    function showNoResultsMessage() {
        const noPostsContainer = document.querySelector('.no-posts');
        
        if (filteredPosts.length === 0) {
            if (!noPostsContainer) {
                createNoResultsMessage();
            } else {
                noPostsContainer.style.display = 'flex';
            }
        } else {
            if (noPostsContainer) {
                noPostsContainer.style.display = 'none';
            }
        }
    }

    function createNoResultsMessage() {
        const noResultsHTML = `
            <div class="no-posts" style="grid-column: 1 / -1; display: flex;">
                <div class="no-posts-content">
                    <div class="no-posts-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"></circle>
                            <path d="m21 21-4.35-4.35"></path>
                        </svg>
                    </div>
                    <h3 class="no-posts-title">No articles found</h3>
                    <p class="no-posts-text">Try adjusting your search or filter criteria to find more content.</p>
                    <button class="clear-filters-btn" onclick="clearAllFilters()">Clear All Filters</button>
                </div>
            </div>
        `;
        
        if (blogPosts) {
            blogPosts.insertAdjacentHTML('beforeend', noResultsHTML);
        }
    }

    function handleViewToggle(event) {
        const clickedBtn = event.currentTarget;
        const newView = clickedBtn.dataset.view;
        
        // Update button states
        viewButtons.forEach(btn => btn.classList.remove('active'));
        clickedBtn.classList.add('active');
        
        // Update grid view
        currentView = newView;
        updateGridView();
    }

    function updateGridView() {
        if (!blogPosts) return;
        
        if (currentView === 'list') {
            blogPosts.classList.add('list-view');
        } else {
            blogPosts.classList.remove('list-view');
        }
    }

    function handleShare(event) {
        event.preventDefault();
        const shareBtn = event.currentTarget;
        const url = shareBtn.dataset.url;
        const title = shareBtn.dataset.title;
        
        if (navigator.share) {
            navigator.share({
                title: title,
                url: url
            }).catch(err => {
                console.log('Error sharing:', err);
                fallbackShare(url, title);
            });
        } else {
            fallbackShare(url, title);
        }
    }

    function fallbackShare(url, title) {
        // Create a temporary input to copy the URL
        const tempInput = document.createElement('input');
        tempInput.value = url;
        document.body.appendChild(tempInput);
        tempInput.select();
        
        try {
            document.execCommand('copy');
            showNotification('Link copied to clipboard!');
        } catch (err) {
            console.log('Failed to copy link:', err);
            showNotification('Unable to copy link');
        }
        
        document.body.removeChild(tempInput);
    }

    function clearAllFilters() {
        if (blogSearch) {
            blogSearch.value = '';
        }
        
        if (categoryFilter) {
            categoryFilter.value = '';
        }
        
        if (sortFilter) {
            sortFilter.value = 'newest';
        }

        searchTerm = '';
        selectedCategory = '';
        sortOption = 'newest';

        applyFilters();
    }

    function handlePageJump(event) {
        const selectedPage = event.target.value;
        const currentUrl = new URL(window.location);
        currentUrl.searchParams.set('page', selectedPage);
        window.location.href = currentUrl.toString();
    }

    function handleKeyboardShortcuts(event) {
        // Ctrl/Cmd + K to focus search
        if ((event.ctrlKey || event.metaKey) && event.key === 'k') {
            event.preventDefault();
            if (blogSearch) {
                blogSearch.focus();
            }
        }
        
        // Escape to clear search
        if (event.key === 'Escape' && blogSearch === document.activeElement) {
            blogSearch.value = '';
            handleSearch();
            blogSearch.blur();
        }
    }

    function preventSearchSubmit(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    }

    function showNotification(message) {
        // Create a simple notification
        const notification = document.createElement('div');
        notification.textContent = message;
        notification.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            background: var(--blog-primary);
            color: white;
            padding: 0.75rem 1rem;
            border-radius: var(--blog-radius);
            font-size: 0.875rem;
            font-weight: 500;
            z-index: 1000;
            box-shadow: var(--blog-shadow-lg);
        `;
        
        document.body.appendChild(notification);
        
        // Remove after 3 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 3000);
    }

    function debounce(func, delay) {
        let timeoutId;
        return function (...args) {
            const context = this;
            clearTimeout(timeoutId);
            timeoutId = setTimeout(() => func.apply(context, args), delay);
        };
    }

    // Make clearAllFilters globally available for the button click
    window.clearAllFilters = clearAllFilters;

})();