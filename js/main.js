(function () {
  "use strict";

  /* Apply .scrolled class to the body as the page is scrolled down */
  function toggleScrolled() {
    const selectBody = document.querySelector("body");
    const selectHeader = document.querySelector("#header");
    if (
      !selectHeader.classList.contains("scroll-up-sticky") &&
      !selectHeader.classList.contains("sticky-top") &&
      !selectHeader.classList.contains("fixed-top")
    )
      return;

    window.scrollY > 100
      ? selectBody.classList.add("scrolled")
      : selectBody.classList.remove("scrolled");
  }

  document.addEventListener("scroll", toggleScrolled);
  window.addEventListener("load", toggleScrolled);

  /* Mobile nav toggle */
  const mobileNavToggleBtn = document.querySelector(".mobile-nav-toggle");

  function mobileNavToogle() {
    document.querySelector("body").classList.toggle("mobile-nav-active");
    mobileNavToggleBtn.classList.toggle("bi-list");
    mobileNavToggleBtn.classList.toggle("bi-x");
  }
  if (mobileNavToggleBtn) {
    mobileNavToggleBtn.addEventListener("click", mobileNavToogle);
  }

  /* Hide mobile nav on same-page/hash links */
  document.querySelectorAll("#navmenu a").forEach((navmenu) => {
    navmenu.addEventListener("click", () => {
      if (document.querySelector(".mobile-nav-active")) {
        mobileNavToogle();
      }
    });
  });

  /* Toggle mobile nav dropdowns */
  document.querySelectorAll(".navmenu .toggle-dropdown").forEach((navmenu) => {
    navmenu.addEventListener("click", function (e) {
      e.preventDefault();
      this.parentNode.classList.toggle("active");
      this.parentNode.nextElementSibling.classList.toggle("dropdown-active");
      e.stopImmediatePropagation();
    });
  });

  /* Preloader */
  const preloader = document.querySelector("#preloader");
  if (preloader) {
    window.addEventListener("load", () => {
      preloader.remove();
    });
  }

  /* Scroll top button */
  let scrollTop = document.querySelector(".scroll-top");

  function toggleScrollTop() {
    if (scrollTop) {
      window.scrollY > 100
        ? scrollTop.classList.add("active")
        : scrollTop.classList.remove("active");
    }
  }
  if (scrollTop) {
    scrollTop.addEventListener("click", (e) => {
      e.preventDefault();
      window.scrollTo({
        top: 0,
        behavior: "smooth",
      });
    });
  }

  window.addEventListener("load", toggleScrollTop);
  document.addEventListener("scroll", toggleScrollTop);

  /* Animation on scroll function and init */
  function aosInit() {
    AOS.init({
      duration: 600,
      easing: "ease-in-out",
      once: true,
      mirror: false,
    });
  }
  window.addEventListener("load", aosInit);

  /* Initiate Pure Counter */
  new PureCounter();

  /* Init swiper sliders */
  function initSwiper() {
    document.querySelectorAll(".init-swiper").forEach(function (swiperElement) {
      let config = JSON.parse(
        swiperElement.querySelector(".swiper-config").innerHTML.trim()
      );

      if (swiperElement.classList.contains("swiper-tab")) {
        initSwiperWithCustomPagination(swiperElement, config);
      } else {
        new Swiper(swiperElement, config);
      }
    });
  }

  window.addEventListener("load", initSwiper);

  /* Frequently Asked Questions Toggle */
  document
    .querySelectorAll(
      ".faq-item h3, .faq-item .faq-toggle, .faq-item .faq-header"
    )
    .forEach((faqItem) => {
      faqItem.addEventListener("click", () => {
        faqItem.parentNode.classList.toggle("faq-active");
      });
    });

  /**
   * Initiate glightbox
   */
  const glightbox = GLightbox({
    selector: ".glightbox",
  });

  /* Init isotope layout and filters */
  document.querySelectorAll(".isotope-layout").forEach(function (isotopeItem) {
    let layout = isotopeItem.getAttribute("data-layout") ?? "masonry";
    let filter = isotopeItem.getAttribute("data-default-filter") ?? "*";
    let sort = isotopeItem.getAttribute("data-sort") ?? "original-order";

    let initIsotope;
    imagesLoaded(isotopeItem.querySelector(".isotope-container"), function () {
      initIsotope = new Isotope(
        isotopeItem.querySelector(".isotope-container"),
        {
          itemSelector: ".isotope-item",
          layoutMode: layout,
          filter: filter,
          sortBy: sort,
        }
      );
    });

    isotopeItem
      .querySelectorAll(".isotope-filters li")
      .forEach(function (filters) {
        filters.addEventListener(
          "click",
          function () {
            isotopeItem
              .querySelector(".isotope-filters .filter-active")
              .classList.remove("filter-active");
            this.classList.add("filter-active");
            initIsotope.arrange({
              filter: this.getAttribute("data-filter"),
            });
            if (typeof aosInit === "function") {
              aosInit();
            }
          },
          false
        );
      });
  });

  /* Correct scrolling position upon page load for URLs containing hash links. */
  window.addEventListener("load", function (e) {
    if (window.location.hash) {
      if (document.querySelector(window.location.hash)) {
        setTimeout(() => {
          let section = document.querySelector(window.location.hash);
          let scrollMarginTop = getComputedStyle(section).scrollMarginTop;
          window.scrollTo({
            top: section.offsetTop - parseInt(scrollMarginTop),
            behavior: "smooth",
          });
        }, 100);
      }
    }
  });

  /* Navmenu Scrollspy */
  let navmenulinks = document.querySelectorAll(".navmenu a");

  function navmenuScrollspy() {
    navmenulinks.forEach((navmenulink) => {
      if (!navmenulink.hash) return;
      let section = document.querySelector(navmenulink.hash);
      if (!section) return;
      let position = window.scrollY + 200;
      if (
        position >= section.offsetTop &&
        position <= section.offsetTop + section.offsetHeight
      ) {
        document
          .querySelectorAll(".navmenu a.active")
          .forEach((link) => link.classList.remove("active"));
        navmenulink.classList.add("active");
      } else {
        navmenulink.classList.remove("active");
      }
    });
  }
  window.addEventListener("load", navmenuScrollspy);
  document.addEventListener("scroll", navmenuScrollspy);
})();

/* Header scroll effect — add .header-scrolled to #header */
window.addEventListener("scroll", function () {
  const header = document.getElementById("header");
  if (window.scrollY > 80) {
    header.classList.add("header-scrolled");
  } else {
    header.classList.remove("header-scrolled");
  }
});

/* Theme toggle: Day / Night */
(function () {
  const KEY = "dps-theme"; // 'day' or 'dark'
  const root = document.documentElement;
  const body = document.body;

  function applyTheme(value) {
    if (value === "dark") {
      root.classList.add("theme-night");
      root.classList.remove("theme-day");
      body.classList.add("theme-night");
      body.classList.remove("theme-day");
    } else {
      root.classList.add("theme-day");
      root.classList.remove("theme-night");
      body.classList.add("theme-day");
      body.classList.remove("theme-night");
    }
    updateToggleIcon(value);
  }

  function updateToggleIcon(value) {
    const btn = document.getElementById("theme-toggle");
    if (!btn) return;
    btn.innerHTML =
      value === "dark"
        ? '<i class="bi bi-sun-fill"></i>'
        : '<i class="bi bi-moon-stars-fill"></i>';
    btn.setAttribute("aria-pressed", value === "dark");
  }

  function init() {
    const saved = localStorage.getItem(KEY);
    const prefersDark =
      window.matchMedia &&
      window.matchMedia("(prefers-color-scheme: dark)").matches;
    const initial = saved || (prefersDark ? "dark" : "day");
    applyTheme(initial);
    document.addEventListener("click", function (e) {
      if (e.target.closest && e.target.closest("#theme-toggle")) {
        const current = root.classList.contains("theme-night") ? "dark" : "day";
        const next = current === "dark" ? "day" : "dark";
        applyTheme(next);
        localStorage.setItem(KEY, next);
      }
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();

// Order Management System - Tanpa Informasi Stok
class OrderSystem {
  constructor() {
    this.products = [];
    this.apiBase = "./api.php";
    this.isInitialized = false;
    this.init();
  }

  async init() {
    try {
      await this.loadProducts();
      this.setupEventListeners();
      this.isInitialized = true;
      console.log("✅ OrderSystem initialized successfully");
    } catch (error) {
      console.error("❌ OrderSystem initialization failed:", error);
      this.showFallbackProducts();
      this.isInitialized = true;
    }
  }

  async loadProducts() {
    try {
      console.log("🔄 Loading products from API...");

      const response = await fetch(
        `${this.apiBase}?action=get_products&t=${Date.now()}`,
        {
          method: "GET",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
          },
        }
      );

      console.log("API Response status:", response.status);

      if (!response.ok) {
        throw new Error(`HTTP error! status: ${response.status}`);
      }

      const result = await response.json();
      console.log("📦 API Response:", result);

      if (result.success) {
        this.products = result.data;
        this.populateProductSelect();
        console.log(`✅ Loaded ${this.products.length} products from API`);
      } else {
        throw new Error(result.message || "Failed to load products");
      }
    } catch (error) {
      console.error("Error loading products from API:", error);
      this.showFallbackProducts();
    }
  }

  populateProductSelect() {
    const select = document.getElementById("productSelect");
    if (!select) {
      console.warn("Product select element not found");
      return;
    }

    select.innerHTML = '<option value="">Pilih Produk</option>';

    this.products.forEach((product) => {
      const option = document.createElement("option");
      option.value = product.id;
      // Hanya tampilkan nama produk dan harga
      option.textContent = `${product.name} - Rp ${product.price.toLocaleString(
        "id-ID"
      )}/kg`;
      option.dataset.price = product.price;

      select.appendChild(option);
    });

    console.log(`✅ Loaded ${this.products.length} products`);
  }

  updateProductPrice(e) {
    const selectedOption = e.target.options[e.target.selectedIndex];
    const priceField = document.getElementById("productPrice");

    if (priceField && selectedOption.dataset.price) {
      const price = parseFloat(selectedOption.dataset.price);
      priceField.value = `Rp ${price.toLocaleString("id-ID")}`;
    } else if (priceField) {
      priceField.value = "";
    }
  }

  showFallbackProducts() {
    console.log("🔄 Using fallback products");
    const select = document.getElementById("productSelect");
    if (select) {
      select.innerHTML = `
                <option value="">Pilih Produk</option>
                <option value="1" data-price="10000">Biji Plastik PP - Rp 10.000/kg</option>
                <option value="2" data-price="25000">Biji Plastik ABS - Rp 25.000/kg</option>
                <option value="3" data-price="14000">Biji Plastik LDPE - Rp 14.000/kg</option>
            `;
    }
  }

  setupEventListeners() {
    // Update price when product selected
    const productSelect = document.getElementById("productSelect");
    if (productSelect) {
      productSelect.addEventListener("change", (e) => {
        this.updateProductPrice(e);
      });
    }

    // Form submission
    const orderForm = document.getElementById("orderForm");
    if (orderForm) {
      orderForm.addEventListener("submit", (e) => {
        e.preventDefault();
        this.submitOrder();
      });
    }
  }

  openOrderModal(productId = "") {
    if (!this.isInitialized) {
      console.warn("⚠️ System not fully initialized, opening modal anyway...");
    }

    try {
      const modalElement = document.getElementById("orderModal");
      if (!modalElement) throw new Error("Order modal not found");

      const modal =
        bootstrap.Modal.getInstance(modalElement) ||
        new bootstrap.Modal(modalElement);

      // Reset form dan harga
      const form = document.getElementById("orderForm");
      if (form) form.reset();
      const priceField = document.getElementById("productPrice");
      if (priceField) priceField.value = "";

      // Muat ulang produk hanya untuk kategori terkait
      const select = document.getElementById("productSelect");
      if (select) {
        select.innerHTML = '<option value="">Memuat produk...</option>';
      }

      // Ambil data produk dari API
      fetch(`${this.apiBase}?action=get_products&t=${Date.now()}`)
        .then((res) => res.json())
        .then((result) => {
          if (!result.success)
            throw new Error(result.message || "Gagal memuat produk");

          // Filter hanya produk yang sesuai dengan ID dari katalog
          const matched = result.data.find((p) => p.id === productId);
          select.innerHTML = "";

          if (matched) {
            const opt = document.createElement("option");
            opt.value = matched.id;
            opt.textContent = `${
              matched.name
            } - Rp ${matched.price.toLocaleString("id-ID")}/kg`;
            opt.dataset.price = matched.price;
            select.appendChild(opt);

            // Auto pilih produk dan isi harga
            select.value = matched.id;
            priceField.value = `Rp ${matched.price.toLocaleString("id-ID")}`;
          } else {
            select.innerHTML =
              '<option value="">Produk tidak ditemukan</option>';
          }
        })
        .catch((err) => {
          console.error("Error loading specific product:", err);
          if (select) {
            select.innerHTML = '<option value="">Gagal memuat produk</option>';
          }
          if (priceField) priceField.value = "";
        });

      modal.show();
    } catch (error) {
      console.error("❌ Gagal membuka modal:", error);
      alert(
        "Terjadi kesalahan saat membuka form order. Silakan refresh halaman."
      );
    }
  }

// Dalam class OrderSystem, perbaiki method submitOrder:

async submitOrder() {
    const form = document.getElementById("orderForm");
    if (!form) {
        alert("Form tidak ditemukan");
        return;
    }

    // Validasi form
    const formData = new FormData(form);
    const validation = this.validateForm(formData);

    if (!validation.isValid) {
        alert(validation.message);
        return;
    }

    // Ambil data produk untuk kalkulasi
    const productId = parseInt(formData.get("product_id"));
    const quantity = parseInt(formData.get("quantity"));
    const selectedProduct = this.products.find(p => p.id === productId);
    
    if (!selectedProduct) {
        alert("Produk tidak ditemukan");
        return;
    }

    // Tidak validasi stok di frontend, biarkan backend yang handle
    // if (selectedProduct.stock < quantity) {
    //     alert(`Stok produk ${selectedProduct.name} tidak mencukupi. Stok tersedia: ${selectedProduct.stock} kg`);
    //     return;
    // }

    // Kalkulasi harga
    const subtotal = quantity * selectedProduct.price;
    const ppn_type = 'no_ppn'; // Default no PPN untuk frontend
    const ppn_amount = 0; // Default no PPN
    const total_amount = subtotal + ppn_amount;

    const orderData = {
        action: "create_order",
        customer_name: formData.get("customer_name").trim(),
        customer_email: formData.get("customer_email").trim(),
        customer_phone: formData.get("customer_phone").trim(),
        customer_address: formData.get("customer_address").trim(),
        notes: formData.get("notes").trim(),
        items: [
            {
                product_id: productId,
                quantity: quantity,
            },
        ],
        ppn_type: ppn_type,
        ppn_amount: ppn_amount,
        total_amount: total_amount
    };

    console.log("🔄 Submitting order to API:", orderData);

    // Show loading state
    this.setLoadingState(true);

    try {
        const response = await fetch(this.apiBase, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
            },
            body: JSON.stringify(orderData),
        });

        console.log("📡 API Response status:", response.status);

        if (!response.ok) {
            const errorText = await response.text();
            console.error("❌ API Error response:", errorText);
            throw new Error(`HTTP error! status: ${response.status}`);
        }

        const result = await response.json();
        console.log("✅ API Response:", result);

        if (result.success) {
            // 1. Tutup modal dan tampilkan pesan sukses
            this.showSuccess(result.message);
            const modal = bootstrap.Modal.getInstance(
                document.getElementById("orderModal")
            );
            if (modal) modal.hide();
            form.reset();

            // 2. Kirim ke WhatsApp admin otomatis
            const adminPhone = "6282112914079";

            const productName = selectedProduct ? selectedProduct.name : "Produk tidak diketahui";

            // Tambahkan informasi stok dalam pesan WA**
            const stockInfo = selectedProduct.stock < quantity ? 
                `⚠️ PERHATIAN: Stok tidak mencukupi! (Tersedia: ${selectedProduct.stock} kg, Dipesan: ${quantity} kg)` : 
                `Stok tersedia: ${selectedProduct.stock} kg`;

            const waMessage = `
Halo Admin 👋

Ada pesanan baru dari website Duo Pertama Sukses:

📦 Produk: ${productName}
📏 Jumlah: ${quantity} Kg
💰 Subtotal: Rp ${subtotal.toLocaleString('id-ID')}
${ppn_type === 'ppn' ? `💳 PPN (11%): Rp ${ppn_amount.toLocaleString('id-ID')}` : ''}
💵 Total: Rp ${total_amount.toLocaleString('id-ID')}
${ppn_type === 'ppn' ? '📋 Termasuk PPN 11%' : '📋 Tidak termasuk PPN'}

${stockInfo}

👤 Nama: ${orderData.customer_name}
📧 Email: ${orderData.customer_email}
📱 No. WA: ${orderData.customer_phone}
📍 Alamat: ${orderData.customer_address}

📝 Catatan:
${orderData.notes || "-"}

Silakan konfirmasi order di dashboard admin.
            `.trim();

            const waLink = `https://wa.me/${adminPhone}?text=${encodeURIComponent(waMessage)}`;
            window.open(waLink, "_blank");
        } else {
            //  API return success: false
            throw new Error(result.message || "Terjadi kesalahan pada server");
        }
    } catch (error) {
        console.error("❌ Order submission error:", error);

        let errorMessage = "Gagal mengirim pesanan: ";

        if (error.name === "TypeError" && error.message.includes("fetch")) {
            errorMessage += "Tidak dapat terhubung ke server. ";
            errorMessage += "Silakan cek koneksi internet Anda.";
        } else if (error.name === "AbortError") {
            errorMessage += "Timeout - Server tidak merespons. ";
            errorMessage += "Silakan coba lagi dalam beberapa saat.";
        } else {
            errorMessage += error.message;
        }

        alert(errorMessage);
    } finally {
        this.setLoadingState(false);
    }
}

  validateForm(formData) {
    const requiredFields = [
      { name: "customer_name", label: "Nama Lengkap" },
      { name: "customer_phone", label: "No. WhatsApp" },
      { name: "customer_email", label: "Email" },
      { name: "product_id", label: "Produk" },
      { name: "quantity", label: "Jumlah" },
    ];

    for (let field of requiredFields) {
      const value = formData.get(field.name);
      if (!value || !value.toString().trim()) {
        return {
          isValid: false,
          message: `${field.label} harus diisi`,
        };
      }
    }

    // Validate phone format
    const phone = formData.get("customer_phone").trim();
    if (!/^[0-9+\-\s()]{10,20}$/.test(phone)) {
      return {
        isValid: false,
        message:
          "Format nomor WhatsApp tidak valid. Gunakan format seperti 081289919002",
      };
    }

    //  Tambahan validasi email
    const email = formData.get("customer_email").trim();
    if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      return {
        isValid: false,
        message:
          "Format email tidak valid. Gunakan format seperti nama@email.com",
      };
    }

    // Validate quantity
    const quantity = parseInt(formData.get("quantity"));
    if (quantity < 1) {
      return {
        isValid: false,
        message: "Jumlah harus lebih dari 0",
      };
    }

    return { isValid: true, message: "" };
  }

  setLoadingState(isLoading) {
    const submitBtn = document.querySelector("#orderModal .btn-primary");
    if (!submitBtn) return;

    const submitText = submitBtn.querySelector(".submit-text");
    const loadingSpinner = submitBtn.querySelector(".loading-spinner");

    if (submitText) submitText.style.display = isLoading ? "none" : "inline";
    if (loadingSpinner)
      loadingSpinner.style.display = isLoading ? "inline" : "none";
    submitBtn.disabled = isLoading;
  }

  showSuccess(message) {
    const successMessage = document.getElementById("successMessage");
    if (successMessage) {
      successMessage.textContent = message;
    }
    const successModal = new bootstrap.Modal(
      document.getElementById("successModal")
    );
    successModal.show();
  }

  showToast(message, type = "info") {
    // Simple toast notification
    const toast = document.createElement("div");
    toast.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
    toast.style.cssText =
      "top: 20px; right: 20px; z-index: 9999; min-width: 300px;";
    toast.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
    document.body.appendChild(toast);

    // Auto remove after 5 seconds
    setTimeout(() => {
      if (toast.parentNode) {
        toast.parentNode.removeChild(toast);
      }
    }, 5000);
  }
}

// Initialize order system
document.addEventListener("DOMContentLoaded", function () {
  window.orderSystem = new OrderSystem();
});

// Global functions
function openOrderForm(productId = "") {
  if (window.orderSystem) {
    window.orderSystem.openOrderModal(productId);
  } else {
    alert("Sistem sedang loading, silakan tunggu sebentar...");
  }
}

function submitOrder() {
  if (window.orderSystem) {
    window.orderSystem.submitOrder();
  } else {
    alert("Sistem sedang loading, coba lagi dalam beberapa detik.");
  }
}

// Function untuk load products dinamis di section produk
async function loadProductsToSection() {
  try {
    const response = await fetch("./api.php?action=get_products");
    const result = await response.json();

    const container = document.getElementById("productsContainer");

    if (result.success && result.data.length > 0) {
      container.innerHTML = ""; // Clear loading spinner

      result.data.forEach((product, index) => {
        const delay = 150 + index * 100;
        const productCard = createProductCard(product, delay);
        container.innerHTML += productCard;
      });

      // Re-initialize AOS untuk animasi baru
      if (typeof AOS !== "undefined") {
        AOS.refresh();
      }
    } else {
      showFallbackProductsSection(container);
    }
  } catch (error) {
    console.error("Error loading products to section:", error);
    const container = document.getElementById("productsContainer");
    showFallbackProductsSection(container);
  }
}

// Function untuk buat product card di section - TANPA INFORMASI STOK
function createProductCard(product, delay) {
  const imageMap = {
    1: "assets/img/produk/biji plastik hitam.jpg",
    2: "assets/img/produk/biji plastik pe bening.jpg",
    3: "assets/img/produk/biji plastik abs hitam.jpg",
    4: "assets/img/produk/biji plastik hitam.jpg",
  };

  const image =
    imageMap[product.id] || "assets/img/produk/biji plastik hitam.jpg";

  return `
        <div class="col-md-6 col-lg-4">
            <article class="unit-card h-100" data-aos="zoom-in" data-aos-delay="${delay}">
                <figure class="unit-media position-relative">
                    <img
                        src="${image}"
                        class="img-fluid"
                        alt="${product.name}"
                        style="height: 250px; object-fit: cover;"
                    />
                    <!-- HAPUS stock badge -->
                    <ul class="social-list">
                        <li>
                            <button type="button" class="social-link" 
                                    onclick="openOrderForm(${product.id})" 
                                    style="background:none; border:none;">
                                <i class="bi bi-cart-fill"></i>
                            </button>
                        </li>
                    </ul>
                </figure>
                <div class="unit-content">
                    <a class="unit-name">${product.name}</a>
                    <p class="unit-role">${getProductType(product.name)}</p>
                    <p class="unit-bio">${product.description}</p>
                    <div class="product-price">
                        <strong class="text-primary">Rp ${product.price.toLocaleString(
                          "id-ID"
                        )}/kg</strong>
                    </div>
                </div>
            </article>
        </div>
    `;
}

// Helper function untuk menentukan tipe produk
function getProductType(productName) {
  const typeMap = {
    pp: "Polypropylene",
    pe: "Polyethylene",
    abs: "Acrylonitrile Butadiene Styrene",
    ps: "Polystyrene",
  };

  const nameLower = productName.toLowerCase();
  for (const [key, value] of Object.entries(typeMap)) {
    if (nameLower.includes(key)) {
      return value;
    }
  }
  return "Plastic Pellet";
}

// Fallback products untuk section jika API error - TANPA INFORMASI STOK
function showFallbackProductsSection(container) {
  const fallbackProducts = [
    {
      id: 1,
      name: "Biji Plastik PP",
      description:
        "Polypropylene adalah jenis plastik termoplastik yang memiliki ketahanan kimia sangat baik, ringan, dan fleksibel. Cocok untuk industri manufaktur yang membutuhkan daya tahan panas dan kemudahan daur ulang.",
      price: 10000,
      type: "Polypropylene",
    },
    {
      id: 2,
      name: "Biji Plastik ABS",
      description:
        "ABS merupakan plastik teknis kuat, tahan benturan, dan memiliki permukaan halus. Cocok untuk produk dengan tampilan estetis dan daya tahan tinggi.",
      price: 25000,
      type: "Acrylonitrile Butadiene Styrene",
    },
    {
      id: 3,
      name: "Biji Plastik LDPE",
      description:
        "LDPE memiliki sifat fleksibel, tahan kelembaban, dan mudah dibentuk. Aman digunakan untuk berbagai produk, termasuk yang bersentuhan dengan konsumsi.",
      price: 14000,
      type: "Polyethylene",
    },
  ];
  
  container.innerHTML = "";

  fallbackProducts.forEach((product, index) => {
    const delay = 150 + index * 100;
    const productCard = createProductCard(product, delay);
    container.innerHTML += productCard;
  });

  if (typeof AOS !== "undefined") {
    AOS.refresh();
  }
}

// Load products ke section ketika page ready
document.addEventListener("DOMContentLoaded", function () {
  loadProductsToSection();
});

// Fungsi konfirmasi order via AJAX
function confirmOrder(orderId) {
  if (!confirm("Konfirmasi order ini dan kurangi stok?")) {
    return;
  }

  const btn = document.querySelector(`[onclick="confirmOrder(${orderId})"]`);
  const originalText = btn.innerHTML;
  btn.innerHTML =
    '<span class="spinner-border spinner-border-sm"></span> Processing...';
  btn.disabled = true;

  fetch(`confirm_order.php?order_id=${orderId}`)
    .then((response) => response.json())
    .then((result) => {
      if (result.success) {
        // Show success message
        showAlert(result.message, "success");

        // Refresh page after 2 seconds to show updated status
        setTimeout(() => {
          window.location.reload();
        }, 2000);
      } else {
        showAlert(result.message, "danger");
        btn.innerHTML = originalText;
        btn.disabled = false;
      }
    })
    .catch((error) => {
      console.error("Error:", error);
      showAlert("Terjadi kesalahan saat konfirmasi order", "danger");
      btn.innerHTML = originalText;
      btn.disabled = false;
    });
}

// Fungsi show alert
function showAlert(message, type) {
  const alertDiv = document.createElement("div");
  alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
  alertDiv.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
  document.querySelector(".container-fluid").prepend(alertDiv);

  // Auto remove after 5 seconds
  setTimeout(() => {
    if (alertDiv.parentNode) {
      alertDiv.remove();
    }
  }, 5000);
}

document.addEventListener("DOMContentLoaded", function () {
  if (window.innerWidth <= 768) {
    new Swiper(".portofolio-slider", {
      slidesPerView: 1,
      spaceBetween: 20,
      pagination: {
        el: ".swiper-pagination",
        clickable: true,
      },
    });
  }
});