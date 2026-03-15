/**
 * Modern Blog JavaScript - Enhanced Search, Filters, and Interactions
 * Features: Search, Category Filter, Sort, View Toggle, Share Modal, Pagination Jump
 */

(function() {
    'use strict';

    // DOM Elements
    const blogSearch = document.getElementById('blog-search');
    const categoryFilter = document.getElementById('category-filter');
    const sortFilter = document.getElementById('sort-filter');
    const resultsCount = document.getElementById('results-count');
    const blogPosts = document.getElementById('blog-posts');
    const viewButtons = document.querySelectorAll('.view-btn');
    const shareButtons = document.querySelectorAll('.share-btn');
    const clearFiltersBtn = document.querySelector('.clear-filters-btn');
    const pageJumpSelect = document.getElementById('page-jump');

    // State
    let allPosts = [];
    let filteredPosts = [];
    let currentView = 'grid';

    // Initialize
    document.addEventListener('DOMContentLoaded', function() {
        initializeBlog();
        setupEventListeners();
        populateCategoryFilter();
    });

    function initializeBlog() {
        // Get all posts
        allPosts = Array.from(document.querySelectorAll('.blog-post-card'));
        filteredPosts = [...allPosts];
        
        // Update results count
        updateResultsCount();
        
        // Set initial view state
        const activeViewBtn = document.querySelector('.view-btn.active');
        if (activeViewBtn) {
            currentView = activeViewBtn.dataset.view;
            updateGridView();
        }
    }

    function setupEventListeners() {
        // Search functionality
        if (blogSearch) {
            blogSearch.addEventListener('input', debounce(handleSearch, 300));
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
        if (clearFiltersBtn) {
            clearFiltersBtn.addEventListener('click', clearAllFilters);
        }

        // Page jump
        if (pageJumpSelect) {
            pageJumpSelect.addEventListener('change', handlePageJump);
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', handleKeyboardShortcuts);
    }

    function populateCategoryFilter() {
        if (!categoryFilter) return;

        const categories = new Set();
        
        allPosts.forEach(post => {
            const category = post.dataset.category;
            if (category && category.trim()) {
                categories.add(category.trim());
            }
        });

        // Clear existing options (except "All Categories")
        const firstOption = categoryFilter.firstElementChild;
        categoryFilter.innerHTML = '';
        categoryFilter.appendChild(firstOption);

        // Add category options
        categories.forEach(category => {
            const option = document.createElement('option');
            option.value = category;
            option.textContent = capitalizeFirst(category);
            categoryFilter.appendChild(option);
        });
    }

    function handleSearch() {
        const searchTerm = blogSearch.value.toLowerCase().trim();
        
        filteredPosts = allPosts.filter(post => {
            const title = post.dataset.title || '';
            const content = post.textContent.toLowerCase();
            
            return title.includes(searchTerm) || content.includes(searchTerm);
        });

        applyFilters();
    }

    function handleCategoryFilter() {
        const selectedCategory = categoryFilter.value.toLowerCase();
        
        if (!selectedCategory) {
            filteredPosts = [...allPosts];
        } else {
            filteredPosts = allPosts.filter(post => {
                const postCategory = post.dataset.category || '';
                return postCategory.includes(selectedCategory);
            });
        }

        // Apply search if active
        if (blogSearch && blogSearch.value.trim()) {
            handleSearch();
            return;
        }

        applyFilters();
    }

    function handleSort() {
        const sortOption = sortFilter.value;
        
        switch (sortOption) {
            case 'newest':
                filteredPosts.sort((a, b) => {
                    const dateA = new Date(a.dataset.date || 0);
                    const dateB = new Date(b.dataset.date || 0);
                    return dateB - dateA;
                });
                break;
            case 'oldest':
                filteredPosts.sort((a, b) => {
                    const dateA = new Date(a.dataset.date || 0);
                    const dateB = new Date(b.dataset.date || 0);
                    return dateA - dateB;
                });
                break;
            case 'title':
                filteredPosts.sort((a, b) => {
                    const titleA = a.dataset.title || '';
                    const titleB = b.dataset.title || '';
                    return titleA.localeCompare(titleB);
                });
                break;
        }

        applyFilters();
    }

    function applyFilters() {
        // Hide all posts
        allPosts.forEach(post => {
            post.style.display = 'none';
        });

        // Show filtered posts
        filteredPosts.forEach(post => {
            post.style.display = 'flex';
        });

        updateResultsCount();
        showNoResultsMessage();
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
        // Reset search
        if (blogSearch) {
            blogSearch.value = '';
        }
        
        // Reset category filter
        if (categoryFilter) {
            categoryFilter.value = '';
        }
        
        // Reset sort filter
        if (sortFilter) {
            sortFilter.value = 'newest';
        }
        
        // Reset filtered posts
        filteredPosts = [...allPosts];
        applyFilters();
        
        showNotification('All filters cleared');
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
            clearTimeout(timeoutId);
            timeoutId = setTimeout(() => func.apply(this, args), delay);
        };
    }

    function capitalizeFirst(str) {
        return str.charAt(0).toUpperCase() + str.slice(1);
    }

    // Make clearAllFilters globally available for the button click
    window.clearAllFilters = clearAllFilters;

})();